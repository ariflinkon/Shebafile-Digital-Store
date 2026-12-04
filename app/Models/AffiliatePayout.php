<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AffiliatePayout extends Model
{
    public const STATUSES = ['requested', 'paid', 'cancelled'];

    protected $fillable = ['affiliate_id', 'amount', 'method', 'details', 'reference', 'status', 'processed_by', 'paid_at', 'note'];

    protected $attributes = ['status' => 'requested'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'details' => 'encrypted:array', 'paid_at' => 'datetime'];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class, 'payout_id');
    }
}
