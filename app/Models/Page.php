<?php

namespace App\Models;

use App\Models\Concerns\HasPublicSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Static page (About, Privacy, Refund policy, a landing page...) made of blocks. Served at /{slug}. */
class Page extends Model
{
    use HasPublicSlug, SoftDeletes;

    public const TEMPLATES = ['default', 'full_width', 'landing'];

    public const PLACEMENTS = ['footer', 'legal'];

    protected $fillable = ['title', 'slug', 'blocks', 'template', 'placement', 'status', 'seo', 'tracking', 'sort', 'published_at', 'created_by'];

    protected $attributes = ['status' => 'draft', 'template' => 'default'];

    protected function casts(): array
    {
        return ['title' => 'array', 'blocks' => 'array', 'seo' => 'array', 'tracking' => 'array', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Page $page) {
            if ($page->status === 'published' && ! $page->published_at) {
                $page->published_at = now();
            }
        });
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function url(?string $locale = null): string
    {
        return static::localeUrl(url('/'.$this->slug), $locale);
    }
}
