<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Coupon extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'code', 'description', 'type', 'amount', 'min_subtotal', 'max_discount', 'starts_at', 'ends_at',
        'usage_limit', 'usage_limit_per_customer', 'product_ids', 'category_ids', 'exclude_sale_items',
        'first_order_only', 'is_active', 'auto_apply', 'created_by', 'affiliate_id',
    ];

    protected $attributes = ['type' => 'percent', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'product_ids' => 'array',
            'category_ids' => 'array',
            'exclude_sale_items' => 'boolean',
            'first_order_only' => 'boolean',
            'is_active' => 'boolean',
            'auto_apply' => 'boolean',
            'usage_limit' => 'integer',
            'usage_limit_per_customer' => 'integer',
            'used_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (Coupon $coupon) => $coupon->code = strtolower(trim($coupon->code)));
    }

    public static function findByCode(?string $code): ?self
    {
        $code = strtolower(trim((string) $code));

        return $code === '' ? null : static::query()->where('code', $code)->first();
    }

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'type', 'amount', 'is_active', 'ends_at', 'usage_limit'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('marketing');
    }

    /** Sales with this coupon credit the affiliate (influencer codes). */
    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }
}
