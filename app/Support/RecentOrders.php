<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Facades\Cache;

/**
 * Social proof on the checkout page: the latest orders with the buyer's phone and e-mail masked.
 * Cached as plain arrays for a minute (models must never go into the file cache).
 */
class RecentOrders
{
    public const LIMIT = 10;

    /** @return list<array{name: string, phone: ?string, email: ?string, item: ?string, status: string, at: string}> */
    public static function latest(): array
    {
        return Cache::remember('storefront.recent_orders', 60, fn () => Order::query()
            ->whereIn('status', ['pending', 'completed'])
            ->with('items:id,order_id,name')
            ->latest('id')->limit(self::LIMIT)
            ->get(['id', 'status', 'customer_name', 'customer_email', 'customer_phone', 'created_at'])
            ->map(fn (Order $order) => [
                'name' => trim((string) $order->customer_name) ?: '—',
                'phone' => self::maskPhone($order->customer_phone),
                'email' => self::maskEmail($order->customer_email),
                'item' => $order->items->first()?->name,
                'status' => $order->status,
                'at' => $order->created_at?->toIso8601String() ?? now()->toIso8601String(),
            ])->all());
    }

    /** 01712348901 → 017****8901 (first 3 and last 4 digits stay). */
    public static function maskPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) < 8) {
            return $digits === '' ? null : str_repeat('*', strlen($digits));
        }

        return substr($digits, 0, 3).str_repeat('*', strlen($digits) - 7).substr($digits, -4);
    }

    /** arif@gmail.com → ar***@gmail.com */
    public static function maskEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }
        [$user, $domain] = explode('@', strtolower($email), 2);

        return mb_substr($user, 0, min(2, max(1, mb_strlen($user) - 1))).'***@'.$domain;
    }
}
