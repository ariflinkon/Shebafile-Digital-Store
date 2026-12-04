<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductQuestion extends Model
{
    protected $fillable = ['product_id', 'user_id', 'name', 'email', 'question', 'answer', 'answered_by', 'answered_at', 'status', 'locale'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function askerName(): string
    {
        $name = trim((string) ($this->name ?: $this->user?->name));

        return $name !== '' ? (preg_split('/\s+/u', $name)[0]) : __('reviews.customer');
    }
}
