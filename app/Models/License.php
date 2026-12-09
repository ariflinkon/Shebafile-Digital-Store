<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A software license key, issued per purchased unit of a product with "has_license". */
class License extends Model
{
    use LogsActivity;

    protected $fillable = [
        'key', 'product_id', 'order_id', 'order_item_id', 'entitlement_id', 'user_id', 'email',
        'status', 'revoke_reason', 'activation_limit', 'expires_at', 'notes',
    ];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'activation_limit' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    /** SF-XXXXX-XXXXX-XXXXX-XXXXX without look-alike characters (0/O, 1/I/L). */
    public static function generateKey(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $prefix = strtoupper(Str::slug((string) setting('delivery.license_prefix', 'SF'), '')) ?: 'SF';

        do {
            $groups = [];
            for ($g = 0; $g < 4; $g++) {
                $chunk = '';
                for ($i = 0; $i < 5; $i++) {
                    $chunk .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
                $groups[] = $chunk;
            }
            $key = $prefix.'-'.implode('-', $groups);
        } while (static::query()->where('key', $key)->exists());

        return $key;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function activations(): HasMany
    {
        return $this->hasMany(LicenseActivation::class)->latest('id');
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        // E-mail matching only for verified addresses, so nobody can claim someone else's purchases.
        return $query->where(fn (Builder $q) => $q->where('user_id', $user->getKey())
            ->when($user->hasVerifiedEmail(), fn (Builder $q) => $q
                ->orWhere(fn (Builder $q) => $q->whereNull('user_id')->where('email', mb_strtolower($user->email)))));
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** active | revoked | expired */
    public function state(): string
    {
        return $this->status === 'revoked' ? 'revoked' : ($this->isExpired() ? 'expired' : 'active');
    }

    public function isUsable(): bool
    {
        return $this->state() === 'active';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'activation_limit', 'expires_at'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('licenses');
    }
}
