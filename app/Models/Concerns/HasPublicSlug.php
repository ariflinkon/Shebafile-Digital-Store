<?php

namespace App\Models\Concerns;

use App\Support\Slug;
use Illuminate\Database\Eloquent\Model;

/**
 * Slug made from the translatable title/name when left empty.
 * The model defines url(?string $locale) and, optionally, $slugSource.
 */
trait HasPublicSlug
{
    public static function bootHasPublicSlug(): void
    {
        static::saving(function (Model $model) {
            if (blank($model->slug)) {
                $model->slug = Slug::unique(static::class, Slug::source($model->{$model->slugSourceAttribute()}), $model->getKey());
            }
        });
    }

    public function slugSourceAttribute(): string
    {
        return property_exists($this, 'slugSource') ? $this->slugSource : 'title';
    }

    abstract public function url(?string $locale = null): string;

    protected static function localeUrl(string $url, ?string $locale): string
    {
        return $locale ? $url.'?lang='.$locale : $url;
    }
}
