<?php

namespace App\Models;

use App\Models\Concerns\HasPublicSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;

class PostCategory extends Model
{
    use HasPublicSlug;

    protected string $slugSource = 'name';

    protected $fillable = ['name', 'slug', 'description', 'sort'];

    protected function casts(): array
    {
        return ['name' => 'array', 'description' => 'array'];
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function url(?string $locale = null): string
    {
        return static::localeUrl(Route::has('blog.category') ? route('blog.category', $this->slug) : url('/blog/category/'.$this->slug), $locale);
    }
}
