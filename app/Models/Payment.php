<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One attempt to pay an order through a gateway. An order can have several (retries). */
class Payment extends Model
{
    public const FINAL_STATUSES = ['success', 'failed', 'cancelled'];

    protected $fillable = [
        'order_id', 'gateway', 'mode', 'merchant_transaction_id', 'gateway_transaction_id', 'amount', 'currency',
        'status', 'method', 'paid_amount', 'redirect_url', 'error', 'verification', 'verified_at', 'ip_address',
    ];

    protected $attributes = ['status' => 'initiated', 'currency' => 'BDT'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'verification' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }

    public function log(string $type, array $payload = []): PaymentEvent
    {
        return $this->events()->create([
            'gateway' => $this->gateway,
            'type' => $type,
            'payload' => $payload,
            'ip_address' => request()?->ip(),
        ]);
    }
}
