<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * An admin-managed popup, slide-in or announcement bar. The storefront asks popups() for the ones that fit the
 * current page and visitor; trigger (delay / scroll / exit / immediate) and "how often" are handled in the browser.
 */
class Popup extends Model
{
    public const KINDS = ['modal' => 'Popup in the middle', 'slide_in' => 'Slide-in (corner)', 'bar' => 'Announcement bar (top)'];

    public const TRIGGERS = ['delay' => 'After a delay', 'scroll' => 'After scrolling', 'exit' => 'Exit intent (leaving the page)', 'immediate' => 'Right away'];

    /** Page kinds a popup can target; anything else is matched as a path pattern such as /blog/*. */
    public const PAGES = ['all' => 'Every page', 'home' => 'Home page', 'product' => 'Product pages', 'shop' => 'Shop and categories',
        'cart' => 'Cart', 'checkout' => 'Checkout', 'blog' => 'Blog', 'help' => 'Help center', 'page' => 'Other pages', 'account' => 'Customer account'];

    public const AUDIENCES = ['all' => 'Everyone', 'guests' => 'Visitors who are not signed in', 'customers' => 'Signed-in customers', 'new_visitors' => 'First visit only'];

    protected $fillable = ['name', 'is_active', 'kind', 'trigger', 'trigger_value', 'title', 'body', 'image', 'button_label', 'button_url',
        'coupon_id', 'collect_email', 'pages', 'exclude_paths', 'audience', 'devices', 'frequency_days', 'priority', 'starts_at', 'ends_at'];

    protected $attributes = ['is_active' => false, 'kind' => 'modal', 'trigger' => 'delay', 'trigger_value' => 5, 'audience' => 'all',
        'devices' => 'all', 'frequency_days' => 7, 'priority' => 0, 'collect_email' => false];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'collect_email' => 'boolean', 'title' => 'array', 'body' => 'array', 'button_label' => 'array',
            'pages' => 'array', 'exclude_paths' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('popups.active'));
        static::deleted(fn () => Cache::forget('popups.active'));
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** Page kind of a route name / path, for targeting. */
    public static function pageKind(?string $route, string $path): string
    {
        $route ??= match (true) {
            str_starts_with($path, '/checkout') => 'checkout',
            $path === '/cart' => 'cart',
            $path === '/shop' || str_starts_with($path, '/category/') => 'shop',
            str_starts_with($path, '/blog') => 'blog.index',
            str_starts_with($path, '/help') => 'help.index',
            str_starts_with($path, '/account') => 'account.dashboard',
            substr_count(trim($path, '/'), '/') === 0 && trim($path, '/') !== '' && Product::query()->where('slug', rawurldecode(trim($path, '/')))->exists() => 'product.show',
            default => null,
        };

        return match (true) {
            $route === 'home' || $path === '/' => 'home',
            str_starts_with((string) $route, 'product.') => 'product',
            in_array($route, ['shop', 'category.show', 'search'], true) || str_starts_with((string) $route, 'shop') || str_starts_with((string) $route, 'category') => 'shop',
            $route === 'cart' => 'cart',
            str_starts_with((string) $route, 'checkout') => 'checkout',
            str_starts_with((string) $route, 'blog.') => 'blog',
            str_starts_with((string) $route, 'help.') => 'help',
            str_starts_with((string) $route, 'account.') => 'account',
            default => 'page',
        };
    }

    public function matches(string $kind, string $path, bool $signedIn, bool $mobile): bool
    {
        $pages = $this->pages ?: ['all'];
        $pathMatch = fn (string $pattern) => Str::is('/'.ltrim(trim($pattern), '/'), $path);
        $included = in_array('all', $pages, true) ? $kind !== 'checkout' : (in_array($kind, $pages, true)
            || collect($pages)->reject(fn ($p) => isset(self::PAGES[$p]))->contains($pathMatch));
        if (! $included || collect($this->exclude_paths ?? [])->filter()->contains($pathMatch)) {
            return false;
        }

        return match ($this->audience) {
            'guests' => ! $signedIn,
            'customers' => $signedIn,
            default => true,
        } && match ($this->devices) {
            'mobile' => $mobile,
            'desktop' => ! $mobile,
            default => true,
        };
    }

    /**
     * Popups for the current request, highest priority first (at most one bar and one popup/slide-in per trigger),
     * ready for the view. Never throws.
     *
     * @return list<array>
     */
    public static function forRequest(?Request $request = null): array
    {
        try {
            $request ??= request();
            // Cached as plain attribute arrays: the cache refuses to unserialize objects (cache.serializable_classes).
            $rows = Cache::remember('popups.active', 600, fn () => static::query()->with('coupon')->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->orderByDesc('priority')->orderByDesc('id')->get()
                ->map(fn (Popup $p) => ['popup' => $p->getAttributes(), 'coupon' => $p->coupon?->getAttributes()])->all());
            $all = collect($rows)->map(fn (array $row) => (new static)->newFromBuilder($row['popup'])
                ->setRelation('coupon', $row['coupon'] ? (new Coupon)->newFromBuilder($row['coupon']) : null));

            $path = '/'.ltrim($request->path(), '/');
            $kind = $request->attributes->get('page_kind') ?? static::pageKind($request->route()?->getName(), $path);
            $signedIn = (bool) $request->user('web');
            $mobile = (bool) preg_match('/Mobile|Android|iPhone|iPad/i', (string) $request->userAgent());
            $locale = app()->getLocale();

            $out = [];
            $taken = [];
            foreach ($all as $popup) {
                if (($popup->starts_at && $popup->starts_at->isFuture()) || ($popup->ends_at && $popup->ends_at->isPast())) {
                    continue;
                }
                $slot = $popup->kind === 'bar' ? 'bar' : $popup->trigger;
                if (isset($taken[$slot]) || ! $popup->matches($kind, $path, $signedIn, $mobile)) {
                    continue;
                }
                if ($popup->coupon && (! $popup->coupon->is_active || $popup->coupon->ends_at?->isPast())) {
                    continue; // the offer has ended: hide the popup instead of showing a dead code
                }
                $taken[$slot] = true;
                $out[] = $popup->toView($locale);
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    public function toView(string $locale): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'trigger' => $this->trigger,
            'trigger_value' => (int) $this->trigger_value,
            'title' => t($this->title, $locale),
            'body' => t($this->body, $locale),
            'image' => $this->image ? Product::imageUrl($this->image) : null,
            'button_label' => t($this->button_label, $locale) ?: null,
            'button_url' => $this->button_url,
            'coupon_code' => $this->coupon ? strtoupper($this->coupon->code) : null,
            'collect_email' => $this->collect_email,
            'subscribe_url' => $this->collect_email ? route('newsletter.subscribe') : null,
            'new_visitors_only' => $this->audience === 'new_visitors',
            'frequency_days' => (int) $this->frequency_days,
            'storage_key' => 'sf_popup_'.$this->id.'_'.$this->updated_at?->timestamp,
            'track_url' => route('popups.track', ['popup' => $this->id, 'event' => '__event__']),
        ];
    }
}
