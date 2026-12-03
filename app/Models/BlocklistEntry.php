<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A blocked e-mail address, e-mail domain or IP address. */
class BlocklistEntry extends Model
{
    use LogsActivity;

    public const TYPES = ['email' => 'E-mail', 'domain' => 'E-mail domain', 'ip' => 'IP address'];

    protected $fillable = ['type', 'value', 'reason', 'expires_at', 'created_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(fn (BlocklistEntry $e) => $e->value = strtolower(trim($e->value)));
        static::saved(fn () => Cache::forget('blocklist'));
        static::deleted(fn () => Cache::forget('blocklist'));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Is this e-mail (or its domain) or IP blocked? Cached list, one query per hour at most. */
    public static function blocks(?string $email = null, ?string $ip = null): bool
    {
        $list = Cache::remember('blocklist', now()->addHour(), fn () => static::query()->active()
            ->get(['type', 'value', 'expires_at'])
            ->map(fn ($e) => [$e->type, $e->value, $e->expires_at?->timestamp])
            ->all());

        $email = strtolower(trim((string) $email));
        $domain = str_contains($email, '@') ? substr(strrchr($email, '@'), 1) : null;

        foreach ($list as [$type, $value, $expires]) {
            if ($expires && $expires < time()) {
                continue;
            }
            if (($type === 'email' && $email !== '' && $value === $email)
                || ($type === 'domain' && $domain && $value === $domain)
                || ($type === 'ip' && $ip && $value === $ip)) {
                return true;
            }
        }

        return false;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['type', 'value', 'reason', 'expires_at'])->useLogName('security');
    }
}
