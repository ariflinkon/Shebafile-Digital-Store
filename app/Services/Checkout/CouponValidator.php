<?php

namespace App\Services\Checkout;

use App\Models\Coupon;
use App\Models\Order;
use Illuminate\Support\Collection;

/** Decides whether a coupon applies to a set of cart lines, and how much it takes off (BDT). */
class CouponValidator
{
    /**
     * @param  Collection<int, CartLine>  $lines
     * @return array{discount: float, error: ?string}
     */
    public function check(?Coupon $coupon, Collection $lines, ?string $email = null, ?int $userId = null): array
    {
        $fail = fn (string $key, array $replace = []) => ['discount' => 0.0, 'error' => __("checkout.coupon.{$key}", $replace)];

        if (! $coupon || ! $coupon->is_active) {
            return $fail('invalid');
        }
        if ($coupon->starts_at?->isFuture()) {
            return $fail('not_started');
        }
        if ($coupon->ends_at?->isPast()) {
            return $fail('expired');
        }
        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            return $fail('used_up');
        }

        $email = $email ? strtolower(trim($email)) : null;
        if (($coupon->usage_limit_per_customer || $coupon->first_order_only) && ($email || $userId)) {
            $paidOrders = Order::query()->paid()
                ->where(fn ($q) => $q->when($email, fn ($q) => $q->orWhere('customer_email', $email))
                    ->when($userId, fn ($q) => $q->orWhere('user_id', $userId)));

            if ($coupon->first_order_only && (clone $paidOrders)->exists()) {
                return $fail('first_order_only');
            }
            if ($coupon->usage_limit_per_customer
                && $coupon->usages()->whereIn('order_id', (clone $paidOrders)->select('id'))->count() >= $coupon->usage_limit_per_customer) {
                return $fail('already_used');
            }
        }

        $eligible = $lines->filter(function (CartLine $line) use ($coupon) {
            if ($coupon->exclude_sale_items && $line->product->isOnSale()) {
                return false;
            }
            if ($coupon->product_ids && ! in_array($line->product->id, array_map('intval', $coupon->product_ids), true)) {
                return false;
            }
            if ($coupon->category_ids) {
                $ids = $line->product->categories()->pluck('categories.id')->all();
                if (! array_intersect($ids, array_map('intval', $coupon->category_ids))) {
                    return false;
                }
            }

            return true;
        });

        $base = round($eligible->sum(fn (CartLine $l) => $l->total()), 2);
        if ($base <= 0) {
            return $fail('not_applicable');
        }
        if ($coupon->min_subtotal !== null && $lines->sum(fn (CartLine $l) => $l->total()) < (float) $coupon->min_subtotal) {
            return $fail('min_subtotal', ['amount' => money($coupon->min_subtotal)]);
        }

        $discount = $coupon->type === 'fixed'
            ? (float) $coupon->amount
            : $base * (float) $coupon->amount / 100;
        if ($coupon->max_discount !== null) {
            $discount = min($discount, (float) $coupon->max_discount);
        }

        return ['discount' => round(min($discount, $base), 2), 'error' => null];
    }

    /**
     * The discount for a cart: the code the customer typed, or else the best automatic offer that fits.
     *
     * @param  Collection<int, CartLine>  $lines
     * @return array{coupon: ?Coupon, discount: float, error: ?string, automatic: bool}
     */
    public function resolve(?string $code, Collection $lines, ?string $email = null, ?int $userId = null): array
    {
        if ($coupon = Coupon::findByCode($code)) {
            return ['coupon' => $coupon, 'automatic' => false] + $this->check($coupon, $lines, $email, $userId);
        }

        $best = ['coupon' => null, 'discount' => 0.0, 'error' => null, 'automatic' => true];
        if ($lines->isEmpty()) {
            return $best;
        }
        foreach (Coupon::query()->where('auto_apply', true)->where('is_active', true)->get() as $offer) {
            $check = $this->check($offer, $lines, $email, $userId);
            if (! $check['error'] && $check['discount'] > $best['discount']) {
                $best = ['coupon' => $offer, 'discount' => $check['discount'], 'error' => null, 'automatic' => true];
            }
        }

        return $best;
    }
}
