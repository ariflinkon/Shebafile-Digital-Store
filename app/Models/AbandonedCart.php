<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A checkout where the customer typed their e-mail/phone but did not place the order. */
class AbandonedCart extends Model
{
    protected $fillable = ['token', 'user_id', 'email', 'phone', 'name', 'lines', 'value', 'locale', 'marketing_consent', 'recovered_order_id', 'recovered_at'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'value' => 'decimal:2', 'marketing_consent' => 'boolean', 'recovered_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recoveredOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'recovered_order_id');
    }

    public function recoverUrl(): string
    {
        return route('cart.recover', $this->token);
    }
}
