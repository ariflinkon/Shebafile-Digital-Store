<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * A menu in one place of the storefront. Items link to a page, category, product, blog post, a store page (route)
 * or any URL, and can have one level of children (mega menu columns / dropdowns).
 * Read with menu('footer_1'): resolved, localized and cached until a menu or a linked record changes.
 */
class Menu extends Model
{
    public const LOCATIONS = [
        'main' => 'Header main menu (mega menus)',
        'header' => 'Header: extra links next to the mega menus',
        'mobile' => 'Mobile menu: extra links',
        'footer_1' => 'Footer column 1',
        'footer_2' => 'Footer column 2',
        'footer_3' => 'Footer column 3',
        'footer_bottom' => 'Footer bottom line (terms, privacy, refund policy…)',
    ];

    public const TYPES = ['url', 'page', 'category', 'product', 'post', 'route', 'none'];

    /**
     * How a top-level item of the main menu opens. "links": a plain link, a dropdown of its sub-links, or a mega menu
     * of columns when sub-links have their own links. The others fill the panel automatically from the catalog.
     */
    public const DISPLAYS = [
        'links' => 'Your links (link, dropdown or mega menu columns)',
        'categories' => 'Automatic: categories with their products',
        'software' => 'Automatic: best-selling software',
        'deals' => 'Automatic: deals link with count',
        'help' => 'Automatic: help panel (downloads, FAQ, contact)',
        'tools' => 'Automatic: tools mega menu',
    ];

    /** Page "Link in" (set on the page itself) → menu location. */
    public const PAGE_PLACEMENTS = ['footer' => 'footer_3', 'legal' => 'footer_bottom'];

    /** Store pages that can be linked without typing a URL. */
    public const ROUTES = [
        'home' => 'Home', 'shop' => 'Shop', 'blog.index' => 'Blog', 'help.index' => 'Help center', 'support.create' => 'Contact support',
        'cart' => 'Cart', 'login' => 'Log in', 'register' => 'Register', 'account.dashboard' => 'My account', 'account.downloads' => 'My downloads',
        'account.orders' => 'My orders', 'affiliate.dashboard' => 'Affiliate program',
        'tools.index' => 'Tools',
    ];

    protected $fillable = ['location', 'title', 'items', 'is_active'];

    protected function casts(): array
    {
        return ['title' => 'array', 'items' => 'array', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::flush());
        static::deleted(fn () => static::flush());
    }

    public static function flush(): void
    {
        foreach (array_keys(config('shebafile.locales', ['bn' => 1, 'en' => 1])) as $locale) {
            Cache::forget('menus.'.$locale);
        }
    }

    /**
     * All active menus for a locale: ['footer_1' => ['title' => '…', 'items' => [['label', 'url', 'new_tab', 'icon', 'badge', 'active', 'children']]]].
     *
     * @return array<string, array{title: string, items: list<array>}>
     */
    public static function resolvedAll(string $locale): array
    {
        return Cache::rememberForever('menus.'.$locale, function () use ($locale) {
            $menus = static::query()->where('is_active', true)->get();
            $ids = [];
            foreach ($menus as $menu) {
                foreach (static::flatten($menu->items ?? []) as $item) {
                    if (in_array($item['type'] ?? 'url', ['page', 'category', 'product', 'post'], true) && filled($item['target'] ?? null)) {
                        $ids[$item['type']][] = (int) $item['target'];
                    }
                }
            }
            $models = ['page' => Page::class, 'category' => Category::class, 'product' => Product::class, 'post' => Post::class];
            $urls = [];
            foreach ($ids as $type => $list) {
                // Only live records: a draft, hidden or deleted target makes its link disappear.
                $query = $models[$type]::query()->whereKey(array_unique($list));
                $type === 'category' ? $query->active() : $query->live();
                foreach ($query->get() as $record) {
                    $urls[$type][$record->getKey()] = ['url' => $record->url($locale), 'name' => t($record->name ?? $record->title ?? null, $locale)];
                }
            }

            $out = [];
            if (! $menus->contains('location', 'main')) {
                $out['main'] = ['title' => '', 'items' => static::resolveItems(static::defaultMain(), [], $locale)];
            }
            foreach ($menus as $menu) {
                $out[$menu->location] = ['title' => t($menu->title, $locale), 'items' => static::resolveItems($menu->items ?? [], $urls, $locale)];
            }

            // Pages with "Link in" set on the page itself are added at the end of their menu.
            foreach (Page::query()->live()->whereNotNull('placement')->orderBy('sort')->get(['id', 'title', 'slug', 'placement']) as $page) {
                $location = static::PAGE_PLACEMENTS[$page->placement] ?? null;
                if ($location) {
                    $out[$location] ??= ['title' => '', 'items' => []];
                    $out[$location]['items'][] = ['label' => t($page->title, $locale), 'url' => $page->url($locale), 'new_tab' => false, 'icon' => null, 'badge' => null, 'children' => []];
                }
            }

            return $out;
        });
    }

    protected static function resolveItems(array $items, array $urls, string $locale): array
    {
        $out = [];
        foreach ($items as $item) {
            $type = $item['type'] ?? 'url';
            $target = $item['target'] ?? null;
            $label = t($item['label'] ?? null, $locale);
            $url = match ($type) {
                'url' => filled($item['url'] ?? null) ? $item['url'] : null,
                'none' => null,
                'route' => $target && Route::has($target) ? rescue(fn () => route($target), null, false) : null,
                default => $urls[$type][(int) $target]['url'] ?? null,
            };
            $display = array_key_exists($item['display'] ?? 'links', static::DISPLAYS) ? ($item['display'] ?? 'links') : 'links';
            $label = $label ?: ($urls[$type][(int) $target]['name'] ?? (static::ROUTES[$target] ?? ''));
            $label = $label ?: match ($display) {
                'categories' => __('store.categories', [], $locale), 'software' => __('store.software', [], $locale),
                'deals' => __('store.deals', [], $locale), 'help' => __('store.help', [], $locale),
                'tools' => __('store.tools.menu', [], $locale), default => '',
            };
            $children = static::resolveItems($item['children'] ?? [], $urls, $locale);
            if ((! $url && ! $children && $display === 'links') || $label === '') {
                continue; // deleted / unpublished target: the link disappears instead of breaking
            }
            $out[] = [
                'label' => $label,
                'url' => $url,
                'new_tab' => (bool) ($item['new_tab'] ?? false),
                'icon' => $item['icon'] ?? null,
                'badge' => t($item['badge'] ?? null, $locale) ?: null,
                'display' => $display,
                'children' => $children,
            ];
        }

        return $out;
    }

    /** The main menu a fresh store starts with (also used until a "main" menu is saved). */
    public static function defaultMain(array $courseLinks = []): array
    {
        $label = fn (string $key) => ['bn' => __($key, [], 'bn'), 'en' => __($key, [], 'en')];

        return [
            ['type' => 'none', 'display' => 'categories', 'label' => $label('store.categories')],
            ['type' => 'url', 'url' => '/shop?type=course', 'display' => 'links', 'label' => $label('store.courses'), 'children' => $courseLinks],
            ['type' => 'url', 'url' => '/shop?type=software', 'display' => 'software', 'label' => $label('store.software')],
            ['type' => 'url', 'url' => '/shop?deal=1', 'display' => 'deals', 'label' => $label('store.deals')],
            ['type' => 'route', 'target' => 'tools.index', 'display' => 'tools', 'label' => $label('store.tools.menu'), 'badge' => ['bn' => 'নতুন', 'en' => 'New']],
            ['type' => 'none', 'display' => 'help', 'label' => $label('store.help')],
            ['type' => 'route', 'target' => 'blog.index', 'display' => 'links', 'label' => $label('store.blog')],
        ];
    }

    /** @return list<array> */
    protected static function flatten(array $items): array
    {
        $flat = [];
        foreach ($items as $item) {
            $flat[] = $item;
            array_push($flat, ...static::flatten($item['children'] ?? []));
        }

        return $flat;
    }

    /** Safe to call from any view: never throws (fresh install, missing table). */
    public static function for(string $location, ?string $locale = null): array
    {
        try {
            return static::resolvedAll($locale ?? app()->getLocale())[$location] ?? ['title' => '', 'items' => []];
        } catch (Throwable) {
            return ['title' => '', 'items' => []];
        }
    }
}
