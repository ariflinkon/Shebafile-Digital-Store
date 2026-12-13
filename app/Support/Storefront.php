<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Shared storefront data: navigation (mega menu), home sections, icons and labels.
 * Cached data holds raw values (translatable arrays, BDT prices), so one cache entry
 * serves every language and currency; formatting happens in the views.
 */
class Storefront
{
    public const CACHE_KEYS = ['storefront.nav', 'storefront.home', 'storefront.stats'];

    /** Icons in public/store/icons.svg (Lucide line icons; brand marks are solid). */
    public const ICONS = [
        'search', 'cart', 'heart', 'user', 'down', 'right', 'left', 'arrow', 'globe', 'course', 'soft', 'book', 'pdf', 'tpl',
        'xls', 'ai', 'lang', 'cap', 'build', 'mail', 'lock', 'shield', 'seal', 'dl', 'key', 'clock', 'inf', 'cert', 'head',
        'receipt', 'refund', 'check', 'tick', 'x', 'menu', 'funnel', 'grid', 'home', 'chat', 'q', 'trophy', 'tag', 'coins',
        'users', 'card', 'rocket', 'ruler', 'map', 'gift', 'fb', 'yt', 'ig', 'wa', 'tg', 'tt', 'fire', 'bolt', 'news', 'calc',
        'brief', 'plane', 'steth', 'store', 'play', 'copy', 'gear', 'bell', 'out', 'cursor', 'eye', 'thumb', 'chart', 'medal',
        'paint', 'video', 'list', 'sparkle', 'cube', 'scales', 'pen', 'clip', 'percent', 'info', 'warn', 'minus', 'plus', 'starf', 'sun', 'moon', 'li', 'xx',
        'unlock', 'file', 'image', 'zip', 'trash', 'link', 'history', 'sliders', 'wand', 'phone', 'layers', 'folder', 'wrench', 'hammer',
        'calendar', 'crown', 'scroll', 'printer', 'refresh', 'wallet',
        // Tool icons (Lucide): calculators, finance, documents, engineering, land, legal, AI, charts, codes, time …
        'bank', 'taxdoc', 'cash', 'exchange', 'dollar', 'piggy', 'handcoins', 'calculator', 'doc', 'sheet', 'word', 'table', 'filechart', 'filesearch',
        'sign', 'hardhat', 'construction', 'drafting', 'compass', 'land', 'measure', 'brick', 'house', 'building', 'factory', 'stamp', 'signature', 'gavel',
        'handshake', 'bot', 'brain', 'sparkles', 'barchart', 'piechart', 'trend', 'linechart', 'qr', 'barcode', 'scan', 'convert', 'code', 'database',
        'terminal', 'timer', 'hourglass', 'alarm', 'checklist', 'clipboard', 'hash', 'sigma', 'function', 'binary', 'weight', 'thermo', 'fuel', 'car',
        'truck', 'pulse', 'pill', 'cake', 'text', 'mic', 'crop', 'palette', 'shapes', 'idcard', 'fingerprint', 'datetime', 'combine', 'split',
        'upload', 'sms', 'power', 'water', 'flame', 'leaf', 'tractor', 'wheat', 'layout', 'blocks', 'pin', 'notebook', 'school', 'bookopen',
        'solar', 'edit',
    ];

    /** Keyword in a category slug/name → icon. First match wins. */
    protected const CATEGORY_ICON_RULES = [
        'ebook|e-book|ই-বুক|বই|book|pdf' => 'book',
        'course|কোর্স|education|শিক্ষা|career' => 'course',
        'software|সফটওয়্যার|app|tool|developer|tech' => 'soft',
        'office|অফিস|business|ব্যবসা|document|ডকুমেন্ট|দলিল' => 'brief',
        'excel|sheet|template|টেমপ্লেট' => 'xls',
        'design|ডিজাইন|creative|3d|graphics' => 'cube',
        'ai|automation|অটোমেশন' => 'ai',
        'language|ভাষা|english|german|ielts' => 'lang',
        'job|চাকরি|exam|পরীক্ষা' => 'cap',
        'land|ভূমি|survey|জরিপ|map|ম্যাপ' => 'map',
        'medical|মেডিকেল|health' => 'steth',
        'visa|ভিসা|travel|abroad' => 'plane',
        'subscription|সাবস্ক্রিপশন|account|অ্যাকাউন্ট' => 'key',
        'download|ডাউনলোড' => 'dl',
        'tax|কর|আয়কর|finance' => 'calc',
        'law|আইন|legal' => 'scales',
    ];

    // ── Icons & labels ───────────────────────────────────────────────────────

    public static function categoryIcon(?Category $category): string
    {
        if (! $category) {
            return 'grid';
        }
        if ($category->icon && in_array($category->icon, self::ICONS, true)) {
            return $category->icon;
        }

        return self::iconFor($category->slug.' '.implode(' ', array_filter((array) $category->name, 'is_string')));
    }

    public static function iconFor(string $text): string
    {
        $text = mb_strtolower($text);
        foreach (self::CATEGORY_ICON_RULES as $pattern => $icon) {
            if (preg_match('/'.$pattern.'/u', $text)) {
                return $icon;
            }
        }

        return 'grid';
    }

    /** Admin icon pickers store heroicon names; this maps them onto the storefront sprite. */
    public static function heroIcon(?string $name): string
    {
        $key = preg_replace('/^heroicon-[os]-/', '', (string) $name);

        return [
            'bolt' => 'bolt', 'shield-check' => 'shield', 'arrow-down-tray' => 'dl', 'clock' => 'clock', 'star' => 'starf',
            'heart' => 'heart', 'sparkles' => 'sparkle', 'check-badge' => 'seal', 'globe-alt' => 'globe', 'device-phone-mobile' => 'soft',
            'computer-desktop' => 'soft', 'document-text' => 'pdf', 'academic-cap' => 'cap', 'chat-bubble-left-right' => 'chat',
            'lifebuoy' => 'head', 'credit-card' => 'card', 'gift' => 'gift', 'rocket-launch' => 'rocket', 'light-bulb' => 'sparkle',
            'cog-6-tooth' => 'gear', 'lock-closed' => 'lock', 'currency-bangladeshi' => 'coins', 'users' => 'users', 'play-circle' => 'play',
            'user-circle' => 'user', 'user' => 'user', 'table-cells' => 'xls', 'book-open' => 'book', 'question-mark-circle' => 'q',
            'envelope' => 'mail', 'shopping-cart' => 'cart', 'shopping-bag' => 'cart', 'receipt-percent' => 'percent', 'receipt-refund' => 'refund',
            'video-camera' => 'video', 'chart-bar' => 'chart', 'document-arrow-down' => 'dl', 'banknotes' => 'coins', 'wrench-screwdriver' => 'gear',
            'information-circle' => 'info', 'exclamation-triangle' => 'warn', 'paint-brush' => 'paint', 'newspaper' => 'news', 'briefcase' => 'brief',
        ][$key] ?? (in_array($key, self::ICONS, true) ? $key : 'check');
    }

    public static function typeIcon(Product $product): string
    {
        return match ($product->type) {
            'course' => 'video',
            'software' => 'soft',
            'bundle' => 'gift',
            'external_link' => 'globe',
            'lead_magnet' => 'gift',
            'membership' => 'key',
            default => 'dl',
        };
    }

    public static function typeLabel(Product $product): string
    {
        return __('store.types.'.$product->type);
    }

    /** WebP thumbnail URL at about $width px, or null (the view then draws the branded placeholder). */
    public static function image(?Product $product, int $width = 480): ?string
    {
        return $product ? Thumbnails::url($product->thumbnail, $width) : null;
    }

    /** Versioned URL of a file in public/store (cache-busted when the file changes). */
    public static function asset(string $path): string
    {
        static $versions = [];
        $versions[$path] ??= @filemtime(public_path('store/'.$path)) ?: '1';

        return '/store/'.$path.'?v='.$versions[$path];
    }

    /** Plain-text excerpt of a translatable rich-text field. */
    public static function excerpt(mixed $html, int $limit = 160): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>'], [' <br', ' </p>', ' </li>'], t($html))));

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $text)), $limit);
    }

    /** "১২" on the Bangla site. */
    public static function num(int|float|string $value): string
    {
        return bn_digits(is_numeric($value) && (float) $value >= 1000 ? number_format((float) $value) : (string) $value);
    }

    // ── Catalogue queries ────────────────────────────────────────────────────

    /** Products a visitor can browse, with what product cards need. */
    public static function catalog(): Builder
    {
        return Product::query()->inCatalog()->with(['categories' => fn ($q) => $q->select('categories.id', 'categories.parent_id', 'categories.name', 'categories.slug', 'categories.icon'),
            'variants' => fn ($q) => $q->where('is_active', true)]);
    }

    /** Products on sale right now. */
    public static function onSale(Builder $query): Builder
    {
        return $query->whereNotNull('sale_price')->whereColumn('sale_price', '<', 'regular_price')
            ->where(fn ($q) => $q->whereNull('sale_starts_at')->orWhere('sale_starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('sale_ends_at')->orWhere('sale_ends_at', '>', now()));
    }

    /** Price customers pay, in SQL (for "under ৳200" and price sorting). */
    public static function priceSql(): string
    {
        $now = "'".now()->toDateTimeString()."'";

        return "(CASE WHEN sale_price IS NOT NULL AND sale_price < regular_price
            AND (sale_starts_at IS NULL OR sale_starts_at <= {$now}) AND (sale_ends_at IS NULL OR sale_ends_at > {$now})
            THEN sale_price ELSE regular_price END)";
    }

    /** Ids of a category and everything under it. */
    public static function subtreeIds(Category $category): array
    {
        $all = self::categoryTree();
        $ids = [$category->id];
        $queue = [$category->id];
        while ($queue) {
            $parent = array_shift($queue);
            foreach ($all->where('parent_id', $parent) as $child) {
                $ids[] = $child->id;
                $queue[] = $child->id;
            }
        }

        return $ids;
    }

    /** All active categories (one query per request). */
    public static function categoryTree(): Collection
    {
        return once(fn () => Category::query()->active()->orderBy('sort')->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'slug', 'icon', 'description', 'image', 'sort']));
    }

    // ── Navigation (mega menu, footer, mobile drawer) ────────────────────────

    /**
     * Top-level categories with product counts (including sub-categories), their children and a
     * few best-selling products each. Cached for 10 minutes; cleared when products change.
     */
    public static function nav(): array
    {
        return Cache::remember('storefront.nav', 600, function () {
            $tree = self::categoryTree();
            $counts = Product::query()->inCatalog()->join('category_product', 'products.id', '=', 'category_product.product_id')
                ->selectRaw('category_product.category_id as cid, products.id as pid')->get()
                ->groupBy('cid')->map(fn ($rows) => $rows->pluck('pid')->all());

            $top = [];
            foreach ($tree->whereNull('parent_id') as $category) {
                $ids = self::subtreeIds($category);
                $productIds = collect($ids)->flatMap(fn ($id) => $counts->get($id, []))->unique()->values();
                if ($productIds->isEmpty()) {
                    continue;
                }
                $products = Product::query()->whereIn('id', $productIds)->orderByDesc('is_featured')->orderByDesc('sales_count')
                    ->limit(6)->get(['id', 'name', 'slug', 'thumbnail', 'regular_price', 'sale_price', 'sale_starts_at', 'sale_ends_at', 'type', 'image_ratio']);
                $top[] = [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'icon' => self::categoryIcon($category),
                    'description' => $category->description,
                    'count' => $productIds->count(),
                    'children' => $tree->where('parent_id', $category->id)
                        ->filter(fn ($c) => collect(self::subtreeIds($c))->contains(fn ($id) => $counts->has($id)))
                        ->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug, 'icon' => self::categoryIcon($c)])->values()->all(),
                    'products' => $products->map(fn (Product $p) => self::cardData($p))->all(),
                ];
            }
            usort($top, fn ($a, $b) => $b['count'] <=> $a['count']);

            $sale = self::onSale(Product::query()->inCatalog())->orderByDesc('sales_count')->first();

            return [
                'categories' => $top,
                'sale_count' => self::onSale(Product::query()->inCatalog())->count(),
                'deal' => $sale ? self::cardData($sale) : null,
                'software' => Product::query()->inCatalog()->where('type', 'software')->orderByDesc('sales_count')->limit(5)
                    ->get()->map(fn (Product $p) => self::cardData($p))->all(),
            ];
        });
    }

    /** Small, cache-safe summary of a product for menus and search. */
    public static function cardData(Product $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'path' => $p->thumbnail,
            'price' => $p->price(),
            'regular' => (float) $p->regular_price,
            'type' => $p->type,
            'ratio' => $p->imageRatio(),
        ];
    }

    // ── Home page ────────────────────────────────────────────────────────────

    public static function home(): array
    {
        return Cache::remember('storefront.home', 600, function () {
            $nav = self::nav();
            $steps = [];
            foreach (array_slice($nav['categories'], 0, 5) as $cat) {
                $lead = collect($cat['products'])->firstWhere('path') ?? $cat['products'][0] ?? null;
                if ($lead) {
                    $steps[] = ['category' => $cat, 'product' => $lead];
                }
            }

            $ids = fn (Builder $q, int $n = 8) => $q->limit($n)->pluck('id')->all();
            $catalog = fn () => Product::query()->inCatalog();

            $tabs = [
                'popular' => $ids($catalog()->orderByDesc('is_featured')->orderByDesc('sales_count')),
                'new' => $ids($catalog()->orderByDesc('published_at')->orderByDesc('id')),
                'budget' => $ids($catalog()->whereRaw(self::priceSql().' <= ?', [(float) setting('store.budget_price', 200)])->where('regular_price', '>', 0)->orderByDesc('sales_count')),
                'sale' => $ids(self::onSale($catalog())->orderByDesc('sales_count')),
            ];
            foreach (array_slice($nav['categories'], 0, 2) as $cat) {
                $category = self::categoryTree()->firstWhere('id', $cat['id']);
                $tabs['cat-'.$cat['id']] = $ids($catalog()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', self::subtreeIds($category)))->orderByDesc('sales_count'));
            }

            return [
                'steps' => $steps,
                'spotlight' => $ids($catalog()->whereNotNull('thumbnail')->orderByDesc('is_featured')->orderByDesc('sales_count'), 3),
                'tabs' => array_filter($tabs),
                'tags' => Tag::query()->withCount(['products' => fn ($q) => $q->inCatalog()])->orderByDesc('products_count')
                    ->limit(8)->get()->filter(fn ($t) => $t->products_count > 0)->map(fn ($t) => ['name' => $t->name, 'slug' => $t->slug])->values()->all(),
            ];
        });
    }

    /** Numbers for the stats row (cached for an hour). */
    public static function stats(): array
    {
        return Cache::remember('storefront.stats', 3600, fn () => [
            'orders' => Order::query()->paid()->count(),
            'products' => Product::query()->inCatalog()->count(),
            'categories' => count(self::nav()['categories']),
        ]);
    }

    /** Load products by id, keeping the given order. */
    public static function productsByIds(array $ids): Collection
    {
        if (! $ids) {
            return collect();
        }
        $found = self::catalog()->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $found->get($id))->filter()->values();
    }

    /**
     * A demo video as a click-to-load embed: YouTube (privacy mode) and Vimeo get an iframe URL,
     * YouTube also a poster image. Other links are shown as a plain "watch" link.
     *
     * @return array{url: string, embed: ?string, poster: ?string}|null
     */
    public static function embedUrl(?string $url): ?array
    {
        if (blank($url)) {
            return null;
        }
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            return ['url' => $url, 'embed' => 'https://www.youtube-nocookie.com/embed/'.$m[1].'?autoplay=1&rel=0', 'poster' => 'https://i.ytimg.com/vi/'.$m[1].'/hqdefault.jpg'];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return ['url' => $url, 'embed' => 'https://player.vimeo.com/video/'.$m[1].'?autoplay=1&dnt=1', 'poster' => null];
        }

        return ['url' => $url, 'embed' => null, 'poster' => null];
    }

    /**
     * How store.js should format a BDT amount the way money() does, for totals that change in the browser
     * (order bumps): {pattern: "৳{n}", rate, locale, decimals}.
     */
    public static function moneyFormat(): array
    {
        $manager = app(CurrencyManager::class);
        $code = $manager->current();
        $currency = $manager->get($code) ?? ['decimals' => 2];
        $bnDigits = app()->getLocale() === 'bn' && setting('locale.bangla_digits', true);

        return [
            'pattern' => preg_replace('/[0-9০-৯]+/u', '{n}', $manager->format(0, $code), 1),
            'rate' => $manager->convert(1, $code),
            'locale' => $bnDigits ? 'bn-BD' : ($code === 'BDT' ? 'en-IN' : 'en-US'),
            'decimals' => (int) $currency['decimals'],
        ];
    }

    /** Ids of the signed-in customer's wishlist (one query per request). */
    public static function wishlistIds(): array
    {
        return once(function () {
            $user = auth('web')->user();

            return $user && feature('wishlist') ? $user->wishlist()->pluck('products.id')->all() : [];
        });
    }

    public static function flush(): void
    {
        foreach (self::CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }
}
