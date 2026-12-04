<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Site-wide settings, stored as one JSON document per group (general, locale,
 * auth, mail, ...). Read with setting('auth.google_enabled'); defaults come
 * from config('shebafile.defaults'). The whole set is cached forever and
 * flushed on save, so a normal page load costs zero queries.
 *
 * Keys listed in config('shebafile.encrypted_settings') are encrypted with
 * APP_KEY before they reach the database and decrypted when read.
 */
class Settings
{
    public const CACHE_KEY = 'shebafile.settings';

    protected ?array $resolved = null;

    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, function () {
                if (! Schema::hasTable('settings')) {
                    return [];
                }

                return Setting::query()->pluck('value', 'key')
                    ->map(fn ($v) => json_decode((string) $v, true) ?? [])
                    ->all();
            });
        } catch (Throwable) {
            $stored = [];
        }

        $all = self::merge(config('shebafile.defaults', []), $stored);

        foreach ($this->encryptedKeys() as $key) {
            $value = Arr::get($all, $key);
            if (is_string($value) && $value !== '') {
                Arr::set($all, $key, $this->decrypt($value));
            }
        }

        return $this->resolved = $all;
    }

    /**
     * Stored values over defaults. Keyed arrays merge key by key; lists (e.g. the events
     * that are switched on) replace the default list instead of merging by index.
     */
    protected static function merge(array $defaults, array $stored): array
    {
        foreach ($stored as $key => $value) {
            $default = $defaults[$key] ?? null;
            $defaults[$key] = is_array($value) && is_array($default) && ! array_is_list($value) && ! array_is_list($default)
                ? self::merge($default, $value)
                : $value;
        }

        return $defaults;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = Arr::get($this->all(), $key);

        return ($value === null || $value === '') ? $default : $value;
    }

    public function group(string $group): array
    {
        return (array) ($this->all()[$group] ?? []);
    }

    /** Stored values of one group only (no defaults merged), secrets still encrypted. */
    public function rawGroup(string $group): array
    {
        $stored = Setting::query()->where('key', $group)->value('value');

        return json_decode((string) $stored, true) ?: [];
    }

    /**
     * Saves a group. Values are merged over what is stored, so a screen that
     * shows only some keys does not wipe the others. A blank value for an
     * encrypted key keeps the stored secret (admin forms never echo secrets back).
     */
    public function setGroup(string $group, array $values): void
    {
        $merged = array_replace($this->rawGroup($group), $values);

        foreach ($this->encryptedKeys() as $key) {
            [$keyGroup, $field] = explode('.', $key, 2) + [1 => null];
            if ($keyGroup !== $group || $field === null || ! array_key_exists($field, $values)) {
                continue;
            }

            $new = $values[$field];
            if ($new === null || $new === '') {
                $old = $this->rawGroup($group)[$field] ?? null;
                $merged[$field] = $old;
            } else {
                $merged[$field] = Crypt::encryptString((string) $new);
            }
        }

        Setting::query()->updateOrCreate(
            ['key' => $group],
            ['value' => json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        );

        $this->flush();
    }

    public function set(string $key, mixed $value): void
    {
        [$group, $field] = explode('.', $key, 2);
        $this->setGroup($group, [$field => $value]);
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->resolved = null;
    }

    public function isEncrypted(string $key): bool
    {
        return in_array($key, $this->encryptedKeys(), true);
    }

    protected function encryptedKeys(): array
    {
        return (array) config('shebafile.encrypted_settings', []);
    }

    protected function decrypt(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null; // APP_KEY changed or value was never encrypted
        }
    }
}
