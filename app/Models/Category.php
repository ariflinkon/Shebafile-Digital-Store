<?php

namespace App\Models;

use App\Support\Slug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Category extends Model
{
    use LogsActivity;

    protected $fillable = ['parent_id', 'name', 'slug', 'description', 'image', 'icon', 'sort', 'is_active', 'seo'];

    protected $attributes = ['is_active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'seo' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Category $category) {
            if (blank($category->slug)) {
                $category->slug = Slug::unique(static::class, Slug::source($category->name), $category->getKey());
            }
        });
        static::updated(function (Category $category) {
            if ($category->wasChanged('slug') && filled($category->getOriginal('slug')) && setting('seo.auto_redirect_slugs', true)) {
                Redirect::point(static::path($category->getOriginal('slug')), static::path($category->slug), 'auto');
            }
        });
    }

    public static function path(string $slug): string
    {
        return '/category/'.$slug;
    }

    public function url(?string $locale = null): string
    {
        $url = Route::has('category.show') ? route('category.show', $this->slug) : url(static::path($this->slug));

        return $locale ? $url.'?lang='.$locale : $url;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withPivot('is_primary');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** "Parent › Child" label for admin selects. */
    public function pathLabel(): string
    {
        return static::pathOptions()[$this->getKey()] ?? t($this->name);
    }

    /** id => "Parent › Child", for selects (one query). */
    public static function pathOptions(): array
    {
        return once(fn () => static::buildPathOptions());
    }

    protected static function buildPathOptions(): array
    {
        $all = static::query()->orderBy('sort')->get(['id', 'parent_id', 'name'])->keyBy('id');
        $label = function (Category $c) use ($all): string {
            $parts = [t($c->name)];
            $p = $all->get($c->parent_id);
            $guard = 0;
            while ($p && $guard++ < 5) {
                array_unshift($parts, t($p->name));
                $p = $all->get($p->parent_id);
            }

            return implode(' › ', $parts);
        };

        return $all->map($label)->sort()->all();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'slug', 'parent_id', 'is_active'])->logOnlyDirty()->useLogName('catalog');
    }
}
