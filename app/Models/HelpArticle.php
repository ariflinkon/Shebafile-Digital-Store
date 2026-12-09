<?php

namespace App\Models;

use App\Models\Concerns\HasPublicSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Knowledge base article: "How to download after paying", "Activate your license"... */
class HelpArticle extends Model
{
    use HasPublicSlug;

    protected $fillable = ['help_category_id', 'title', 'slug', 'body', 'status', 'is_featured', 'sort', 'seo'];

    protected $attributes = ['status' => 'published'];

    protected function casts(): array
    {
        return ['title' => 'array', 'body' => 'array', 'seo' => 'array', 'is_featured' => 'boolean'];
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(HelpCategory::class, 'help_category_id');
    }

    public function urlAttributes(): array
    {
        return ['slug', 'help_category_id'];
    }

    public function url(?string $locale = null): string
    {
        $category = $this->relationLoaded('category') && $this->category?->id === $this->help_category_id
            ? $this->category : HelpCategory::query()->find($this->help_category_id);

        return static::localeUrl(url('/help/'.($category?->slug ?? 'general').'/'.$this->slug), $locale);
    }

    /** Share of "Yes, this helped" answers, or null before anyone voted. */
    public function helpfulPercent(): ?int
    {
        $total = $this->helpful_yes + $this->helpful_no;

        return $total ? (int) round($this->helpful_yes / $total * 100) : null;
    }
}
