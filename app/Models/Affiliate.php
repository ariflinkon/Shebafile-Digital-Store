<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A customer who promotes ShebaFile for a commission on the sales they bring. */
class Affiliate extends Model
{
    public const STATUSES = ['pending', 'active', 'suspended', 'rejected'];

    public const PAYOUT_METHODS = ['bkash', 'nagad', 'rocket', 'bank'];

    protected $fillable = ['user_id', 'code', 'status', 'commission_rate', 'payout_method', 'payout_details', 'website',
        'promotion_plan', 'admin_note', 'approved_at'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['commission_rate' => 'decimal:2', 'payout_details' => 'encrypted:array', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Affiliate $affiliate) {
            $affiliate->code = static::uniqueCode($affiliate->code ?: (string) $affiliate->user?->name);
        });
    }

    /** Short, readable code from the name ("karim", "karim2"...), digits when the name is not Latin. */
    public static function uniqueCode(string $wanted): string
    {
        $base = Str::limit(Str::lower(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($wanted))), 16, '') ?: 'sf'.random_int(1000, 9999);
        $code = $base;
        while (static::query()->where('code', $code)->exists()) {
            $code = $base.random_int(2, 999);
        }

        return $code;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function rate(): float
    {
        return (float) ($this->commission_rate ?? setting('affiliates.commission_rate', 10));
    }

    public function link(string $path = '/'): string
    {
        $url = url($path);

        return $url.(str_contains($url, '?') ? '&' : '?').'ref='.$this->code;
    }

    /** Approved commissions not paid out yet (clawbacks included). */
    public function balance(): float
    {
        return round((float) $this->commissions()->where('status', 'approved')->whereNull('payout_id')->sum('amount'), 2);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(AffiliatePayout::class);
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }
}
