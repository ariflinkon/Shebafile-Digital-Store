<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * URL slugs that keep Bangla (and any other script) readable, the same way
 * WordPress/WooCommerce did: "৩৩০০-কম্পিউটার-ফাইল", "revit-bim-course".
 */
class Slug
{
    public static function make(string $text, int $max = 120): string
    {
        $text = mb_strtolower(trim(\Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text));
        // Keep letters, combining marks (Bangla vowel signs) and digits; everything else becomes a dash.
        $slug = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $text) ?? '';
        $slug = trim($slug, '-');
        $slug = rtrim(mb_substr($slug, 0, $max), '-');

        return $slug !== '' ? $slug : Str::lower(Str::random(8));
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
