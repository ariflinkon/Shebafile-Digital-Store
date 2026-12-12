<?php

namespace App\Models;

use App\Services\Tools\ToolService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tool on /tools. "builtin" tools have a view in resources/views/tools/builtin; "bundle" tools are HTML, JS and
 * CSS added in the admin (or imported as a zip). Paid tools show a free summary; the details need a one-time
 * unlock or a 1/3/6-month plan.
 */
class Tool extends Model
{
    protected $fillable = [
        'slug', 'name', 'summary', 'description', 'icon', 'source', 'type', 'requires_login', 'unlock_price', 'unlock_hours',
        'is_active', 'is_featured', 'sort_order', 'code', 'config',
    ];

    protected $attributes = ['source' => 'builtin', 'type' => 'free', 'icon' => 'calc', 'requires_login' => true, 'unlock_hours' => 24, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'summary' => 'array',
            'description' => 'array',
            'code' => 'array',
            'config' => 'array',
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

    /** Can be bought at all: a paid tool with an unlock price or at least one active plan. */
    public function isForSale(): bool
    {
        return $this->isPaid() && ((float) $this->unlock_price > 0 || $this->plans->where('is_active', true)->isNotEmpty());
    }
}
