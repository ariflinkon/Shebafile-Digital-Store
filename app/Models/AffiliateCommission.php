<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffiliateCommission extends Model
{
    public const STATUSES = ['pending', 'approved', 'paid', 'rejected'];

    protected $fillable = ['affiliate_id', 'order_id', 'base_amount', 'rate', 'amount', 'status', 'source', 'payout_id', 'note', 'approved_at'];

    protected $attributes = ['status' => 'pending', 'source' => 'link'];

    protected function casts(): array
    {
        return ['base_amount' => 'decimal:2', 'rate' => 'decimal:2', 'amount' => 'decimal:2', 'approved_at' => 'datetime'];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(AffiliatePayout::class, 'payout_id');
    }
}
