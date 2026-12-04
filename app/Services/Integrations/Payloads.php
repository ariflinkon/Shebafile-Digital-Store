<?php

namespace App\Services\Integrations;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\Ticket;
use App\Models\User;

/**
 * The JSON shape of store objects, shared by the REST API and webhooks, so an n8n / Zapier flow
 * sees the same fields everywhere. Money is in BDT as numbers; dates are ISO 8601.
 */
class Payloads
{
    public static function order(Order $order): array
    {
        $order->loadMissing('items.product:id,slug,type');

        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'currency' => 'BDT',
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount_total,
            'gift_card' => (float) $order->gift_card_total,
            'total' => (float) $order->total,
            'refunded' => (float) $order->refunded_total,
            'coupons' => $order->coupon_codes ?? [],
            'payment_method' => $order->payment_method,
            'payment_method_title' => $order->payment_method_title,
            'transaction_id' => $order->transaction_id,
            'customer' => [
                'id' => $order->user_id,
                'name' => $order->customer_name,
                'email' => $order->customer_email,
                'phone' => $order->customer_phone,
                'marketing_consent' => (bool) $order->marketing_consent,
                'country' => $order->billing['country'] ?? null,
                'locale' => $order->locale,
            ],
            'items' => $order->items->map(fn (OrderItem $item) => [
                'product_id' => $item->product_id,
                'slug' => $item->product?->slug,
                'type' => $item->product?->type,
                'name' => $item->name,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'total' => (float) $item->total,
            ])->values()->all(),
            'attribution' => $order->attribution,
            'affiliate_id' => $order->meta['affiliate']['id'] ?? null,
            'created_via' => $order->created_via,
            'created_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
            'admin_url' => url(config('shebafile.admin_path').'/orders/'.$order->id),
        ];
    }

    public static function product(Product $product): array
    {
        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'type' => $product->type,
            'status' => $product->status,
            'name' => $product->name,
            'url' => $product->url(),
            'regular_price' => (float) $product->regular_price,
            'sale_price' => $product->sale_price !== null ? (float) $product->sale_price : null,
            'price' => (float) $product->price(),
            'currency' => 'BDT',
            'image' => Product::imageUrl($product->thumbnail),
            'sales_count' => $product->sales_count,
            'rating' => ['average' => (float) $product->rating_avg, 'count' => $product->rating_count],
            'published_at' => $product->published_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }

    public static function customer(User $user, bool $withStats = false): array
    {
        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'email_verified' => $user->hasVerifiedEmail(),
            'email_marketing_consent' => (bool) $user->email_marketing_consent,
            'phone_marketing_consent' => (bool) $user->phone_marketing_consent,
            'locale' => $user->locale,
            'country' => $user->country,
            'source' => $user->source,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
        if ($withStats) {
            $paid = Order::query()->ownedBy($user)->paid();
            $data['orders_count'] = (clone $paid)->count();
            $data['total_spent'] = round((float) (clone $paid)->sum('total'), 2);
        }

        return $data;
    }

    public static function coupon(Coupon $coupon): array
    {
        return [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'type' => $coupon->type,
            'amount' => (float) $coupon->amount,
            'is_active' => (bool) $coupon->is_active,
            'starts_at' => $coupon->starts_at?->toIso8601String(),
            'ends_at' => $coupon->ends_at?->toIso8601String(),
            'usage_limit' => $coupon->usage_limit,
            'used_count' => $coupon->used_count,
        ];
    }

    public static function ticket(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'number' => $ticket->number,
            'subject' => $ticket->subject,
            'category' => $ticket->category,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'customer' => ['name' => $ticket->name, 'email' => $ticket->email, 'user_id' => $ticket->user_id],
            'order_id' => $ticket->order_id,
            'last_message' => $ticket->publicMessages()->latest('id')->value('body'),
            'created_at' => $ticket->created_at?->toIso8601String(),
            'admin_url' => url(config('shebafile.admin_path').'/tickets/'.$ticket->id),
        ];
    }

    public static function review(Review $review): array
    {
        $review->loadMissing('product:id,slug,name', 'user:id,name,email');

        return [
            'id' => $review->id,
            'product' => ['id' => $review->product_id, 'slug' => $review->product?->slug, 'name' => t($review->product?->name, 'en')],
            'customer' => ['id' => $review->user_id, 'name' => $review->user?->name, 'email' => $review->user?->email],
            'rating' => $review->rating,
            'title' => $review->title,
            'body' => $review->body,
            'status' => $review->status,
            'verified_purchase' => $review->verified_purchase,
            'created_at' => $review->created_at?->toIso8601String(),
        ];
    }
}
