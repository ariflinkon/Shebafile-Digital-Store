<?php

namespace App\Models;

use App\Models\Concerns\HasPublicSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Route;

/** Blog post (Bangla + English), with optional products promoted at the end. */
class Post extends Model
{
    use HasPublicSlug, SoftDeletes;

    public const STATUSES = ['draft', 'published', 'scheduled'];

    protected $fillable = ['post_category_id', 'title', 'slug', 'excerpt', 'body', 'cover_image', 'product_ids', 'status',
        'is_featured', 'seo', 'author_id', 'published_at'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'title' => 'array', 'excerpt' => 'array', 'body' => 'array', 'product_ids' => 'array', 'seo' => 'array',
            'is_featured' => 'boolean', 'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            if ($post->status === 'published' && ! $post->published_at) {
                $post->published_at = now();
            }
            // ~200 words a minute, counted on the longer language.
            $words = collect((array) $post->body)->map(fn ($html) => count(preg_split('/\s+/u', trim(strip_tags((string) $html)), -1, PREG_SPLIT_NO_EMPTY)))->max() ?? 0;
            $post->reading_minutes = max(1, (int) ceil($words / 200));
        });
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('status', ['published', 'scheduled'])->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class, 'post_category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Products promoted in the post, in the chosen order (only ones on sale). */
    public function products(): Collection
    {
        $ids = array_map('intval', (array) $this->product_ids);

        return Product::query()->live()->whereIn('id', $ids)->get()->sortBy(fn (Product $p) => array_search($p->id, $ids, true))->values();
    }

    public function coverUrl(): ?string
    {
        return Product::imageUrl($this->cover_image);
    }

    public function url(?string $locale = null): string
    {
        return static::localeUrl(Route::has('blog.show') ? route('blog.show', $this->slug) : url('/blog/'.$this->slug), $locale);
    }
}
