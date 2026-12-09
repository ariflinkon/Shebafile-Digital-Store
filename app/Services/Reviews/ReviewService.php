<?php

namespace App\Services\Reviews;

use App\Models\Entitlement;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\Integrations\Payloads;
use Illuminate\Validation\ValidationException;

class ReviewService
{
    /** The customer's purchase of this product (not refunded), if any. */
    public function purchase(User $user, Product $product): ?Entitlement
    {
        return Entitlement::query()->ownedBy($user)->where('product_id', $product->id)->whereNull('revoked_at')->oldest('id')->first();
    }

    /** Why this customer cannot review the product, or null when they can. */
    public function blockReason(?User $user, Product $product): ?string
    {
        return match (true) {
            ! feature('reviews') || ! $product->allow_reviews => 'closed',
            ! $user => 'login',
            setting('reviews.buyers_only', true) && ! $this->purchase($user, $product) => 'buyers_only',
            default => null,
        };
    }

    /** Create or update the customer's one review of a product. Editing sends it back for approval. */
    public function submit(User $user, Product $product, array $data): Review
    {
        if ($reason = $this->blockReason($user, $product)) {
            throw ValidationException::withMessages(['rating' => __('reviews.blocked.'.$reason)]);
        }
        $purchase = $this->purchase($user, $product);
        $verified = (bool) $purchase;
        $autoApprove = setting('reviews.auto_approve', false) && $verified
            && (int) $data['rating'] >= (int) setting('reviews.auto_approve_min_rating', 4);

        $review = Review::query()->firstOrNew(['product_id' => $product->id, 'user_id' => $user->id]);
        $review->fill([
            'order_id' => $purchase?->order_id,
            'rating' => (int) $data['rating'],
            'title' => $data['title'] ?? null,
            'body' => $data['body'] ?? null,
            'verified_purchase' => $verified,
            'locale' => app()->getLocale(),
            'status' => $autoApprove ? 'approved' : 'pending',
        ])->save();
        webhook('review.submitted', fn () => Payloads::review($review));

        return $review;
    }

    /** Count per star (5 → 1) of approved reviews, for the rating bars. */
    public function distribution(Product $product): array
    {
        $counts = Review::query()->approved()->where('product_id', $product->id)
            ->selectRaw('rating, count(*) as c')->groupBy('rating')->pluck('c', 'rating');

        return collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($star) => [$star => (int) ($counts[$star] ?? 0)])->all();
    }
}
