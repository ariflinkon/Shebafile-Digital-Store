<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Old URL → new URL (301 permanent or 302 temporary). */
class Redirect extends Model
{
    public const CACHE_KEY = 'seo.redirects';

    protected $fillable = ['from_path', 'to_url', 'status_code', 'is_active', 'hits', 'last_hit_at', 'source'];

    protected $attributes = ['status_code' => 301, 'is_active' => true, 'hits' => 0, 'source' => 'admin'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'status_code' => 'integer', 'last_hit_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Redirect $redirect) {
            $redirect->from_path = static::normalize($redirect->from_path);
        });
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** "/Product/Old-Slug/?x=1" and "https://shebafile.com/product/old-slug/" both become "/product/old-slug". */
    public static function normalize(?string $path): string
    {
        $path = (string) (parse_url(trim((string) $path), PHP_URL_PATH) ?? '');
        $path = '/'.trim(rawurldecode($path), '/');

        return mb_strtolower($path);
    }

    /** All active redirects, cached: from_path => [to_url, status, id]. */
    public static function map(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->where('is_active', true)
            ->get(['id', 'from_path', 'to_url', 'status_code'])
            ->mapWithKeys(fn (Redirect $r) => [$r->from_path => [$r->to_url, $r->status_code, $r->id]])->all());
    }

    /** Add (or update) a redirect; a redirect pointing at the old address now points at the new one (no chains). */
    public static function point(string $from, string $to, string $source = 'admin', int $status = 301): ?self
    {
        $from = static::normalize($from);
        if ($from === static::normalize($to) || $from === '/') {
            return null;
        }
        static::query()->where('to_url', $from)->update(['to_url' => $to]);
        static::query()->where('from_path', static::normalize($to))->delete(); // the new address is live again

        return static::updateOrCreate(['from_path' => $from], ['to_url' => $to, 'status_code' => $status, 'is_active' => true, 'source' => $source]);
    }
}
