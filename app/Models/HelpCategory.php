<?php

namespace App\Models;

use App\Models\Concerns\HasPublicSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;

class HelpCategory extends Model
{
    use HasPublicSlug;

    protected string $slugSource = 'name';

    protected $fillable = ['name', 'slug', 'description', 'icon', 'sort'];

    protected function casts(): array
    {
        return ['name' => 'array', 'description' => 'array'];
    }

    public function articles(): HasMany
    {
        return $this->hasMany(HelpArticle::class)->orderBy('sort')->orderBy('id');
    }

    public function url(?string $locale = null): string
    {
        return static::localeUrl(Route::has('help.category') ? route('help.category', $this->slug) : url('/help/'.$this->slug), $locale);
    }
}
