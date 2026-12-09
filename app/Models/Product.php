<?php

namespace App\Models;

use App\Support\Slug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A digital product. Every product is a one-time purchase; prices are BDT.
 * Translatable fields (name, descriptions, purchase note) are {"bn": "...", "en": "..."}.
 */
class Product extends Model
{
    use LogsActivity, SoftDeletes;

    public const TYPES = ['download', 'course', 'software', 'bundle', 'external_link', 'lead_magnet', 'membership', 'gift_card'];

    public const STATUSES = ['draft', 'published', 'scheduled', 'private'];

    public const VISIBILITIES = ['catalog_search', 'catalog', 'search', 'hidden'];

    public const RELATION_TYPES = ['related', 'upsell', 'cross_sell', 'frequently_bought', 'downsell', 'order_bump'];

    protected $fillable = [
        'type', 'status', 'visibility', 'name', 'slug', 'sku', 'short_description', 'description', 'blocks',
        'regular_price', 'sale_price', 'sale_starts_at', 'sale_ends_at', 'usd_price', 'is_featured',
        'is_preorder', 'available_at', 'waitlist_enabled', 'sold_individually',
        'access_type', 'access_days', 'download_limit', 'download_expiry_days', 'purchase_note', 'external_delivery',
        'has_license', 'license_activation_limit', 'license_validity_days', 'certificate_enabled',
        'thumbnail', 'gallery', 'demo_video_url', 'live_preview_url', 'sample_file',
        'allow_reviews', 'attributes', 'seo', 'tracking', 'meta', 'sort', 'published_at', 'source', 'legacy_id', 'created_by',
    ];

    protected $attributes = [
        'type' => 'download',
        'status' => 'draft',
        'visibility' => 'catalog_search',
        'access_type' => 'lifetime',
        'source' => 'admin',
        'regular_price' => 0,
        'sold_individually' => true,
        'allow_reviews' => true,
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'short_description' => 'array',
            'description' => 'array',
            'blocks' => 'array',
            'purchase_note' => 'array',
            'external_delivery' => 'array',
            'gallery' => 'array',
            'attributes' => 'array',
            'seo' => 'array',
            'tracking' => 'array',
            'meta' => 'array',
            'regular_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'usd_price' => 'decimal:2',
            'rating_avg' => 'decimal:2',
            'sale_starts_at' => 'datetime',
            'sale_ends_at' => 'datetime',
            'available_at' => 'datetime',
            'published_at' => 'datetime',
            'is_featured' => 'boolean',
            'is_preorder' => 'boolean',
            'waitlist_enabled' => 'boolean',
            'sold_individually' => 'boolean',
            'allow_reviews' => 'boolean',
            'access_days' => 'integer',
            'download_limit' => 'integer',
            'download_expiry_days' => 'integer',
            'has_license' => 'boolean',
            'certificate_enabled' => 'boolean',
            'license_activation_limit' => 'integer',
            'license_validity_days' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (blank($product->slug)) {
                $product->slug = Slug::unique(static::class, Slug::source($product->name), $product->getKey());
            }
            if ($product->status === 'published' && ! $product->published_at) {
                $product->published_at = now();
            }
            if ($product->access_type !== 'limited') {
                $product->access_days = null;
            }
        });
        // Renamed URL: the old address keeps working (301) so links and Google rankings are not lost.
        static::updated(function (Product $product) {
            if ($product->wasChanged('slug') && filled($product->getOriginal('slug')) && setting('seo.auto_redirect_slugs', true)) {
                $old = (clone $product)->forceFill(['slug' => $product->getOriginal('slug')]);
                Redirect::point(parse_url($old->url(), PHP_URL_PATH), parse_url($product->url(), PHP_URL_PATH), 'auto');
            }
        });
    }

    // ── Relations ────────────────────────────────────────────────────────────

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withPivot('is_primary');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort');
    }

    /**
     * Description for the product page, ready to print unescaped: the staff-written custom HTML (scripts and inline
     * event handlers removed) when that mode is on, else the rich-text description.
     */
    public function descriptionHtml(?string $locale = null): string
    {
        $meta = (array) $this->meta;
        if (! empty($meta['description_is_html'])) {
            $html = t($meta['description_html'] ?? null, $locale);

            return (string) preg_replace(['~<script\b[^>]*>.*?</script\s*>~is', '~<script\b[^>]*/?>~i', '~\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '~(href|src)\s*=\s*(["\']?)\s*javascript:~i'],
                ['', '', '', '$1=$2#'], $html);
        }

        return (string) t($this->description, $locale);
    }

    /** Active tier marked default, else the first active tier; null when the product has no tiers. */
    public function defaultVariant(): ?ProductVariant
    {
        $variants = $this->relationLoaded('variants') ? $this->variants->where('is_active', true)
            : $this->variants()->where('is_active', true)->get();

        return $variants->firstWhere('is_default', true) ?? $variants->first();
    }

    /** "From ৳X" for products with tiers: the lowest active tier price, else the product price. */
    public function fromPrice(): float
    {
        $variants = $this->relationLoaded('variants') ? $this->variants->where('is_active', true)
            : $this->variants()->where('is_active', true)->get();

        return $variants->isEmpty() ? $this->price() : (float) $variants->map->price()->min();
    }

    public function files(): HasMany
    {
        return $this->hasMany(ProductFile::class)->orderBy('sort');
    }

    /** Products included in this bundle. */
    public function bundleProducts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'bundle_items', 'bundle_id', 'product_id')->withPivot('sort')->orderByPivot('sort');
    }

    /** Related / upsell / cross-sell / order bump … products. */
    public function relatedProducts(?string $type = null): BelongsToMany
    {
        $relation = $this->belongsToMany(self::class, 'product_relations', 'product_id', 'related_product_id')
            ->withPivot(['type', 'special_price', 'sort'])->orderByPivot('sort');

        return $type ? $relation->wherePivot('type', $type) : $relation;
    }

    /**
     * Products a membership pass gives access to: the chosen products, live products in the chosen categories,
     * or every live product (meta.membership_all). Gift cards, other passes and bundles' own files are never included.
     *
     * @return Collection<int, Product>
     */
    public function membershipProducts(): Collection
    {
        if ($this->type !== 'membership') {
            return collect();
        }
        $meta = (array) $this->meta;
        $query = static::query()->live()->whereKeyNot($this->id)->whereNotIn('type', ['gift_card', 'membership']);
        if (empty($meta['membership_all'])) {
            $categories = array_filter(array_map('intval', (array) ($meta['membership_categories'] ?? [])));
            $chosen = $this->bundleProducts()->pluck('products.id')->all();
            if (! $categories && ! $chosen) {
                return collect();
            }
            $query->where(fn ($query) => $query->whereKey($chosen)
                ->when($categories, fn ($query) => $query->orWhereHas('categories', fn ($query) => $query->whereKey($categories))));
        }

        return $query->get();
    }

    public function waitlist(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ProductQuestion::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('sort')->orderBy('id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(CourseLesson::class)->orderBy('sort')->orderBy('id');
    }

    /** Public page of the product (the storefront route arrives with the design). */
    public function url(?string $locale = null): string
    {
        $url = Route::has('product.show') ? route('product.show', $this->slug) : url('/product/'.$this->slug);

        return $locale ? $url.'?lang='.$locale : $url;
    }

    /** Public URL of an uploaded image path (thumbnail, gallery). */
    public static function imageUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : Storage::disk('uploads')->url($path);
    }

    public function isCourse(): bool
    {
        return $this->type === 'course';
    }

    /** Files buyers can download right now. */
    public function activeFiles(): HasMany
    {
        return $this->files()->where('is_active', true);
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    /** Live products: published (or scheduled whose time has come). */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('status', 'published')
            ->orWhere(fn (Builder $q) => $q->where('status', 'scheduled')->where('published_at', '<=', now())));
    }

    /** Bought now, delivered later: a live pre-order whose release date has not come yet. */
    public function isAwaitingRelease(): bool
    {
        return $this->is_preorder && $this->available_at !== null && $this->available_at->isFuture();
    }

    /** Can be bought right now (live and not "coming soon"). Pre-orders can be bought before release. */
    public function isPurchasable(): bool
    {
        return in_array($this->status, ['published', 'scheduled'], true)
            && ($this->status === 'published' || ($this->published_at && $this->published_at->isPast()));
    }

    /** Shows a "notify me" form: waitlist switched on and the product cannot be bought yet. */
    public function acceptsWaitlist(): bool
    {
        return (bool) $this->waitlist_enabled && in_array($this->status, ['published', 'scheduled'], true)
            && (! $this->isPurchasable() || $this->isAwaitingRelease());
    }

    /** Shown in shop listings. */
    public function scopeInCatalog(Builder $query): Builder
    {
        return $query->live()->whereIn('visibility', ['catalog_search', 'catalog']);
    }

    public function scopeSearchable(Builder $query): Builder
    {
        return $query->live()->whereIn('visibility', ['catalog_search', 'search']);
    }

    // ── Pricing ──────────────────────────────────────────────────────────────

    public function isOnSale(): bool
    {
        if ($this->sale_price === null || (float) $this->sale_price >= (float) $this->regular_price) {
            return false;
        }

        return (! $this->sale_starts_at || $this->sale_starts_at->isPast())
            && (! $this->sale_ends_at || $this->sale_ends_at->isFuture());
    }

    /** Price the customer pays now (BDT). */
    public function price(): float
    {
        return $this->isOnSale() ? (float) $this->sale_price : (float) $this->regular_price;
    }

    public function discountPercent(): int
    {
        return $this->isOnSale() && (float) $this->regular_price > 0
            ? (int) round(100 - ($this->price() / (float) $this->regular_price * 100))
            : 0;
    }

    public function isFree(): bool
    {
        return $this->price() <= 0;
    }

    public function isLive(): bool
    {
        return $this->status === 'published'
            || ($this->status === 'scheduled' && $this->published_at?->isPast());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'status', 'visibility', 'regular_price', 'sale_price', 'sale_starts_at', 'sale_ends_at', 'type'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('catalog');
    }
}
