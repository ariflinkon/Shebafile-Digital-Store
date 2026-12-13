<?php

namespace App\Models;

use App\Services\Tools\ToolService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A tool on /tools. "builtin" tools have a view in resources/views/tools/builtin; "bundle" tools are HTML, JS and
 * CSS added in the admin (or imported as a zip). Paid tools show a free summary; the details need a one-time
 * unlock or a 1/3/6-month plan.
 */
class Tool extends Model
{
    protected $fillable = [
        'slug', 'name', 'summary', 'description', 'icon', 'custom_icon', 'source', 'type', 'requires_login', 'unlock_price', 'unlock_hours',
        'export_fee_enabled', 'export_price', 'export_formats', 'export_hours', 'category_ids',
        'is_active', 'is_featured', 'sort_order', 'code', 'config',
    ];

    /** Files a tool can export; with an export fee the chosen ones need a payment first. */
    public const EXPORT_FORMATS = ['pdf' => 'PDF', 'excel' => 'Excel', 'word' => 'Word'];

    protected $attributes = ['source' => 'builtin', 'type' => 'free', 'icon' => 'calc', 'requires_login' => true, 'unlock_hours' => 24, 'is_active' => true,
        'export_fee_enabled' => false, 'export_hours' => 24];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'summary' => 'array',
            'description' => 'array',
            'code' => 'array',
            'config' => 'array',
            'export_formats' => 'array',
            'category_ids' => 'array',
            'export_fee_enabled' => 'boolean',
            'export_price' => 'decimal:2',
            'export_hours' => 'integer',
            'requires_login' => 'boolean',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'unlock_price' => 'decimal:2',
            'unlock_hours' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $forget = fn () => ToolService::forgetCache();
        static::saved($forget);
        static::deleted($forget);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function plans(): HasMany
    {
        return $this->hasMany(ToolPlan::class)->orderBy('months');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(ToolSubscription::class);
    }

    public function unlocks(): HasMany
    {
        return $this->hasMany(ToolUnlock::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function isPaid(): bool
    {
        return $this->type === 'paid';
    }

    public function title(): string
    {
        return t($this->name);
    }

    /** A tool setting from Admin → Tools → Settings, else the default in config/shebafile.php (tool_defaults). */
    public function setting(string $key, mixed $default = null): mixed
    {
        $value = $this->config[$key] ?? null;

        return filled($value) ? $value : config("shebafile.tool_defaults.{$this->slug}.{$key}", $default);
    }

    /** Can be bought at all: a paid tool with an unlock price or at least one active plan with a price. */
    public function isForSale(): bool
    {
        return $this->isPaid() && ((float) $this->unlock_price > 0 || $this->salePlans()->isNotEmpty());
    }

    /** Active plans that cost something (a 0 ৳ plan can never be paid through the gateway, so it is not offered). */
    public function salePlans()
    {
        return $this->plans->where('is_active', true)->filter(fn (ToolPlan $plan) => (float) $plan->price > 0)->values();
    }

    /** Exports (PDF / Excel / Word) need a separate payment: switched on, priced and with at least one format. */
    public function hasExportFee(): bool
    {
        return $this->export_fee_enabled && (float) $this->export_price > 0 && $this->exportFormats() !== [];
    }

    /** @return list<string> pdf | excel | word */
    public function exportFormats(): array
    {
        return array_values(array_intersect(array_keys(self::EXPORT_FORMATS), (array) $this->export_formats));
    }

    /** Public URL of the uploaded icon (SVG / PNG / WebP), or null to use the built-in icon. */
    public function customIconUrl(): ?string
    {
        return self::iconUrl($this->custom_icon);
    }

    public static function iconUrl(?string $path): ?string
    {
        return filled($path) ? (str_starts_with($path, 'http') ? $path : Storage::disk('uploads')->url($path)) : null;
    }
}
