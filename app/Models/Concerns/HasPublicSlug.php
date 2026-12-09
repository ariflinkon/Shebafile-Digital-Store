<?php

namespace App\Models\Concerns;

use App\Models\Redirect;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Model;

/**
 * Slug made from the translatable title/name when left empty, and a 301 from the
 * old address when the public URL changes (renamed slug, moved category).
 * The model defines url(?string $locale) and, optionally, $slugSource.
 */
trait HasPublicSlug
{
    protected ?string $previousPath = null;

    public static function bootHasPublicSlug(): void
    {
        static::saving(function (Model $model) {
            if (blank($model->slug)) {
                $model->slug = Slug::unique(static::class, Slug::source($model->{$model->slugSourceAttribute()}), $model->getKey());
            }
        });
        static::updating(function (Model $model) {
            if ($model->isDirty($model->urlAttributes())) {
                $old = $model->newInstance([], true)->setRawAttributes($model->getRawOriginal(), true);
                $model->previousPath = parse_url($old->url(), PHP_URL_PATH);
            }
        });
        static::updated(function (Model $model) {
            if ($model->previousPath && setting('seo.auto_redirect_slugs', true)) {
                Redirect::point($model->previousPath, parse_url($model->url(), PHP_URL_PATH), 'auto');
            }
            $model->previousPath = null;
        });
    }

    public function slugSourceAttribute(): string
    {
        return property_exists($this, 'slugSource') ? $this->slugSource : 'title';
    }

    /** Columns that change the public address. */
    public function urlAttributes(): array
    {
        return ['slug'];
    }

    abstract public function url(?string $locale = null): string;

    protected static function localeUrl(string $url, ?string $locale): string
    {
        return $locale ? $url.'?lang='.$locale : $url;
    }
}
