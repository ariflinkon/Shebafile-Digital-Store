<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseSection extends Model
{
    protected $fillable = ['product_id', 'title', 'sort'];

    protected $attributes = ['sort' => 0];

    protected function casts(): array
    {
        return ['title' => 'array'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(CourseLesson::class, 'section_id')->orderBy('sort')->orderBy('id');
    }
}
