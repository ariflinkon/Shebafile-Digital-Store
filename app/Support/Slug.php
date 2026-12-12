<?php

namespace App\Support;

use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * URL slugs. Pages, categories and posts may keep Bangla ("৩৩০০-কম্পিউটার-ফাইল");
 * product URLs are English only (a-z, 0-9 and dashes): "revit-bim-course".
 */
class Slug
{
    /** What an English-only (product) slug must look like. */
    public const ASCII_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public static function make(string $text, int $max = 120): string
    {
        $text = mb_strtolower(trim(\Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text));
        // Keep letters, combining marks (Bangla vowel signs) and digits; everything else becomes a dash.
        $slug = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $text) ?? '';
        $slug = trim($slug, '-');
        $slug = rtrim(mb_substr($slug, 0, $max), '-');

        return $slug !== '' ? $slug : Str::lower(Str::random(8));
    }

    /** English-only slug: Bangla and other scripts are transliterated to Latin letters. */
    public static function ascii(string $text, int $max = 120): string
    {
        $slug = trim(rtrim(substr(Str::slug($text), 0, $max), '-'), '-');

        return $slug !== '' ? $slug : 'item-'.Str::lower(Str::random(6));
    }

    public static function isAscii(?string $slug): bool
    {
        return is_string($slug) && preg_match(self::ASCII_PATTERN, $slug) === 1;
    }

    /** Slug source for a translatable name: English when given (cleaner URLs), else the Bangla name. */
    public static function source(mixed $name): string
    {
        return is_array($name) && filled($name['en'] ?? null) ? (string) $name['en'] : t($name, 'bn');
    }

    /** A slug not yet used in the given model's table (ignores $ignoreId). */
    public static function unique(string $modelClass, string $text, ?int $ignoreId = null, string $column = 'slug'): string
    {
        $base = static::make($text);
        $slug = $base;
        $i = 2;

        while (static::exists($modelClass, $column, $slug, $ignoreId)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * Products and static pages share the root address (shebafile.com/{slug}), so a slug must be free in both
     * and must not be a store route (shop, cart, blog …).
     */
    public static function takenAtRoot(string $slug, ?Model $except = null): bool
    {
        $slug = mb_strtolower($slug);
        if (in_array($slug, PageResource::reservedSlugs(), true)) {
            return true;
        }
        $product = Product::withTrashed()->where('slug', $slug)
            ->when($except instanceof Product, fn ($q) => $q->whereKeyNot($except->getKey()))->exists();
        $page = Page::query()->where('slug', $slug)
            ->when($except instanceof Page, fn ($q) => $q->whereKeyNot($except->getKey()))->exists();

        return $product || $page;
    }

    /** A free root slug for a product (English only) or page. */
    public static function uniqueAtRoot(string $text, ?Model $except = null, bool $ascii = false): string
    {
        $base = $ascii ? static::ascii($text) : static::make($text);
        $slug = $base;
        $i = 2;
        while (static::takenAtRoot($slug, $except)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    protected static function exists(string $modelClass, string $column, string $slug, ?int $ignoreId): bool
    {
        /** @var Builder $query */
        $query = $modelClass::query();
        if (method_exists($modelClass, 'bootSoftDeletes')) {
            $query->withTrashed();
        }

        return $query->where($column, $slug)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }
}
