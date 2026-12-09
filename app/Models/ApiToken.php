<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A key for the REST API (n8n, Zapier, scripts). Only its SHA-256 hash is stored. */
class ApiToken extends Model
{
    public const ABILITIES = [
        'orders:read', 'orders:write', 'products:read', 'customers:read', 'coupons:read', 'coupons:write', 'tickets:read', 'reports:read',
    ];

    protected $fillable = ['name', 'token_hash', 'prefix', 'abilities', 'created_by', 'last_used_at', 'last_used_ip', 'expires_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['abilities' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** Create a token; returns [model, plain token]. The plain token is never stored. */
    public static function issue(string $name, array $abilities, ?User $creator = null, ?\DateTimeInterface $expiresAt = null): array
    {
        $plain = 'sf_'.Str::random(40);
        $token = static::create([
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 10),
            'abilities' => array_values(array_intersect($abilities, self::ABILITIES)),
            'created_by' => $creator?->id,
            'expires_at' => $expiresAt,
        ]);

        return [$token, $plain];
    }

    public static function findValid(?string $plain): ?self
    {
        if (! $plain || ! str_starts_with($plain, 'sf_')) {
            return null;
        }
        $token = static::query()->where('token_hash', hash('sha256', $plain))->first();

        return $token && ! $token->revoked_at && (! $token->expires_at || $token->expires_at->isFuture()) ? $token : null;
    }

    public function can(string $ability): bool
    {
        return in_array($ability, $this->abilities ?? [], true);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
