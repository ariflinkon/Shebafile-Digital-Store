<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Prepaid store credit in BDT, spent at checkout (partly or fully). */
class GiftCard extends Model
{
    protected $fillable = ['code', 'initial_value', 'balance', 'status', 'expires_at', 'recipient_name', 'recipient_email', 'sender_name',
        'message', 'purchaser_id', 'order_id', 'order_item_id', 'created_by', 'locale', 'sent_at'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['initial_value' => 'decimal:2', 'balance' => 'decimal:2', 'expires_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (GiftCard $card) {
            $card->code = $card->code ? static::normalize($card->code) : static::newCode();
            $card->balance ??= $card->initial_value;
            $card->recipient_email = $card->recipient_email ? mb_strtolower(trim($card->recipient_email)) : null;
        });
        static::created(fn (GiftCard $card) => webhook('gift_card.issued', fn () => [
            'id' => $card->id, 'code' => $card->code, 'value' => (float) $card->initial_value, 'balance' => (float) $card->balance,
            'expires_at' => $card->expires_at?->toIso8601String(), 'order_id' => $card->order_id, 'purchaser_id' => $card->purchaser_id,
            'recipient_email' => $card->recipient_email,
        ]));
    }

    /** "ABCD-EFGH-JKLM-NPQR": no 0/O/1/I, easy to read out on the phone. */
    public static function newCode(): string
    {
        do {
            $code = collect(range(1, 4))->map(fn () => collect(range(1, 4))->map(fn () => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)])->join(''))->join('-');
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    public static function normalize(string $code): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        return strlen($clean) === 16 ? implode('-', str_split($clean, 4)) : strtoupper(trim($code));
    }

    public static function findByCode(?string $code): ?self
    {
        return filled($code) ? static::query()->where('code', static::normalize($code))->first() : null;
    }

    /** Why this card cannot be used now, or null. */
    public function problem(): ?string
    {
        return match (true) {
            $this->status !== 'active' => 'disabled',
            $this->expires_at && $this->expires_at->isPast() => 'expired',
            (float) $this->balance <= 0 => 'empty',
            default => null,
        };
    }

    public function maskedCode(): string
    {
        return '••••-••••-••••-'.substr($this->code, -4);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class)->latest('id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function purchaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'purchaser_id');
    }
}
