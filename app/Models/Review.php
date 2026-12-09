<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Review extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $fillable = ['product_id', 'user_id', 'order_id', 'author_name', 'rating', 'title', 'body', 'status', 'verified_purchase',
        'reply', 'replied_at', 'replied_by', 'locale', 'source'];

    protected $attributes = ['status' => 'pending', 'verified_purchase' => false, 'source' => 'site'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'verified_purchase' => 'boolean', 'replied_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // The product's star average only counts approved reviews.
        static::saved(function (Review $review) {
            if ($review->wasChanged(['status', 'rating', 'product_id']) || $review->wasRecentlyCreated) {
                static::refreshRating($review->product_id);
                if ($review->wasChanged('product_id') && $review->getOriginal('product_id')) {
                    static::refreshRating($review->getOriginal('product_id'));
                }
            }
        });
        static::deleted(fn (Review $review) => static::refreshRating($review->product_id));
    }

    public static function refreshRating(int $productId): void
    {
        $row = static::query()->where('product_id', $productId)->where('status', 'approved')
            ->toBase()->selectRaw('count(*) as c, avg(rating) as a')->first();
        DB::table('products')->where('id', $productId)->update([
            'rating_count' => (int) $row->c,
            'rating_avg' => round((float) $row->a, 2),
        ]);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Public name: "Karim A." (first name + initial), never the e-mail. */
    public function displayName(): string
    {
        $name = trim((string) ($this->author_name ?: $this->user?->name));
        if ($name === '') {
            return __('reviews.customer');
        }
        $parts = preg_split('/\s+/u', $name);

        return count($parts) > 1 ? $parts[0].' '.mb_substr(end($parts), 0, 1).'.' : $parts[0];
    }
}
