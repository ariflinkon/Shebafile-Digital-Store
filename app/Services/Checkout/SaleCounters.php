<?php

namespace App\Services\Checkout;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Coupon "used" counts and product "sold" counts for a paid order, however it became paid (gateway, free order,
 * gift card, staff or the API). Counted once per order: a flag in the order's meta guards repeats.
 */
class SaleCounters
{
    public const FLAG = 'counters_recorded';

    public static function record(Order $order): void
    {
        if ($order->created_via === 'import') {
            return; // imported history: the old shop's numbers were imported with the products
        }

        DB::transaction(function () use ($order) {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();
            if (! $locked || ! empty(((array) $locked->meta)[self::FLAG])) {
                return;
            }
            $locked->forceFill(['meta' => [...(array) $locked->meta, self::FLAG => true]])->saveQuietly();
            $order->setAttribute('meta', $locked->meta)->syncOriginalAttribute('meta');

            foreach ($locked->couponUsages()->with('coupon')->get() as $usage) {
                $usage->coupon?->increment('used_count');
            }
            // One sale per unit bought, not per order line.
            $quantities = $locked->items()->whereNotNull('product_id')->groupBy('product_id')
                ->selectRaw('product_id, sum(quantity) as units')->pluck('units', 'product_id');
            foreach ($quantities as $productId => $units) {
                DB::table('products')->where('id', $productId)->increment('sales_count', max(1, (int) $units));
            }
        });
    }
}
