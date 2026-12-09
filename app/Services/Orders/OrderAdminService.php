<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Auth\AccountProvisioner;
use App\Services\Checkout\PaymentService;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Orders made by staff (phone / bKash sales, gifts, replacements) and refunds with an amount. */
class OrderAdminService
{
    /**
     * @param  array{name: string, email: string, phone?: ?string, items: list<array{product_id: int, variant_id?: ?int, quantity?: int, unit_price?: ?float}>,
     *               paid: bool, payment_method?: ?string, transaction_id?: ?string, send_email?: bool, note?: ?string, discount?: ?float}  $data
     */
    public function createManual(array $data, User $staff): Order
    {
        $email = mb_strtolower(trim($data['email']));
        $products = Product::query()->with('variants')->whereKey(array_column($data['items'], 'product_id'))->get()->keyBy('id');

        return DB::transaction(function () use ($data, $email, $products, $staff) {
            $customer = app(AccountProvisioner::class)->findByEmail($email)
                ?? app(AccountProvisioner::class)->createCustomer($email, ['name' => $data['name'], 'phone' => Phone::normalize($data['phone'] ?? null)], 'admin_order');

            $order = Order::create([
                'user_id' => $customer->id,
                'status' => 'pending',
                'currency' => 'BDT',
                'display_currency' => 'BDT',
                'exchange_rate' => 1,
                'customer_name' => trim($data['name']),
                'customer_email' => $email,
                'customer_phone' => Phone::normalize($data['phone'] ?? null),
                'billing' => ['country' => 'BD'],
                'created_via' => 'admin',
                'locale' => $customer->locale ?: config('app.locale'),
                'meta' => ['created_by' => $staff->id, 'no_delivery_email' => ! ($data['send_email'] ?? true)],
            ]);

            $subtotal = 0.0;
            foreach ($data['items'] as $row) {
                $product = $products->get((int) $row['product_id']) ?? throw ValidationException::withMessages(['items' => __('A product was not found.')]);
                $variant = filled($row['variant_id'] ?? null) ? $product->variants->firstWhere('id', (int) $row['variant_id']) : null;
                $quantity = max(1, (int) ($row['quantity'] ?? 1));
                $unit = filled($row['unit_price'] ?? null) ? round((float) $row['unit_price'], 2) : ($variant ? $variant->price() : $product->price());
                $order->items()->create([
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'name' => t($product->name, 'bn').($variant ? ' ('.t($variant->name, 'bn').')' : ''),
                    'sku' => $variant?->sku ?: $product->sku,
                    'quantity' => $quantity,
                    'unit_price' => $unit,
                    'total' => round($unit * $quantity, 2),
                ]);
                $subtotal += $unit * $quantity;
            }
            $discount = min($subtotal, max(0, round((float) ($data['discount'] ?? 0), 2)));
            $order->update(['subtotal' => round($subtotal, 2), 'discount_total' => $discount, 'total' => round($subtotal - $discount, 2)]);
            $order->addNote(__('Order created in the admin by :name.', ['name' => $staff->name]).(filled($data['note'] ?? null) ? ' '.$data['note'] : ''), $staff);

            if ($data['paid'] ?? false) {
                $method = $data['payment_method'] ?: 'manual';
                app(PaymentService::class)->markPaid($order, $method, __(ucfirst($method)), $data['transaction_id'] ?? null);
            }

            return $order->fresh();
        });
    }

    /**
     * Record money given back. A full refund sets the order to "refunded" (all access removed); a partial one keeps the
     * order and removes access only to the chosen items. The money itself is returned outside the site (EPS / bKash).
     *
     * @param  list<int>  $itemIds  order items whose access ends
     */
    public function refund(Order $order, float $amount, string $reason, array $itemIds, User $staff): Order
    {
        $left = round((float) $order->total - (float) $order->refunded_total, 2);
        if ($amount <= 0 || $amount > $left) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount from 1 to :max.', ['max' => $left])]);
        }

        return DB::transaction(function () use ($order, $amount, $reason, $itemIds, $staff, $left) {
            $full = abs($amount - $left) < 0.01;
            $order->refunded_total = round((float) $order->refunded_total + $amount, 2);
            if ($full) {
                $order->status = 'refunded'; // access, gift cards and commissions follow the status
            }
            $order->save();

            if (! $full && $itemIds) {
                $order->entitlements()->whereIn('order_item_id', $itemIds)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => 'refunded']);
                $order->licenses()->whereIn('order_item_id', $itemIds)->where('status', 'active')->update(['status' => 'revoked', 'revoke_reason' => 'refunded']);
            }
            $order->addNote(__('Refunded :amount (:kind). Reason: :reason', [
                'amount' => money($amount, 'BDT', false), 'kind' => $full ? __('full') : __('partial'), 'reason' => $reason,
            ]), $staff);

            return $order->fresh();
        });
    }
}
