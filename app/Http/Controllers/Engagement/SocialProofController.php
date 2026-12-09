<?php

namespace App\Http\Controllers\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Recent real purchases for the "someone just bought" toast. Only paid orders, only a first name (or initial)
 * and a city / district; never e-mail, phone or amounts. Cached for 5 minutes per language.
 */
class SocialProofController extends Controller
{
    public function index(): JsonResponse
    {
        if (! feature('social_proof')) {
            return response()->json(['enabled' => false, 'items' => []])->header('Cache-Control', 'public, max-age=300');
        }

        $locale = app()->getLocale();
        $items = Cache::remember('social-proof.feed.'.$locale, 300, fn () => static::feed($locale));

        return response()->json([
            'enabled' => true,
            'settings' => [
                'first_delay' => (int) setting('social_proof.first_delay', 8),
                'interval' => (int) setting('social_proof.interval', 25),
                'per_page_max' => (int) setting('social_proof.per_page_max', 4),
                'hide_on' => array_values((array) setting('social_proof.hide_on', ['checkout', 'cart'])),
            ],
            'items' => array_map(fn ($i) => $i + ['ago' => now()->parse($i['at'])->locale($locale)->diffForHumans()], $items),
        ])->header('Cache-Control', 'public, max-age=60');
    }

    /** @return list<array{name: string, place: ?string, product: string, url: string, image: ?string, at: string}> */
    public static function feed(string $locale): array
    {
        $orders = Order::query()->paid()
            ->where('created_via', '!=', 'import')
            ->where('paid_at', '>=', now()->subDays(max(1, (int) setting('social_proof.days', 14))))
            ->where('paid_at', '<=', now()->subMinutes((int) setting('social_proof.min_age_minutes', 2)))
            ->with(['items' => fn ($query) => $query->whereNotNull('product_id')->where('kind', 'product'), 'items.product'])
            ->latest('paid_at')->limit(max(1, min(50, (int) setting('social_proof.limit', 15))))
            ->get(['id', 'customer_name', 'billing', 'paid_at', 'locale']);

        $items = [];
        foreach ($orders as $order) {
            $product = $order->items->map->product->first(fn ($p) => $p && $p->isPurchasable() && in_array($p->visibility, ['catalog_search', 'catalog', 'search'], true));
            if (! $product) {
                continue;
            }
            $items[] = [
                'name' => static::displayName((string) $order->customer_name, $locale),
                'place' => static::place((array) $order->billing, $locale),
                'product' => t($product->name, $locale),
                'url' => $product->url(),
                'image' => $product->thumbnail ? $product::imageUrl($product->thumbnail) : null,
                'at' => $order->paid_at->toIso8601String(),
            ];
        }

        return $items;
    }

    protected static function displayName(string $name, string $locale): string
    {
        $first = Str::of($name)->squish()->explode(' ')->first() ?: '';
        $someone = $locale === 'bn' ? 'একজন' : 'Someone';

        return match (setting('social_proof.names', 'first')) {
            'none' => $someone,
            'initial' => $first !== '' ? mb_strtoupper(mb_substr($first, 0, 1)).'.' : $someone,
            default => $first !== '' ? Str::limit(Str::title($first), 20, '') : $someone,
        };
    }

    protected static function place(array $billing, string $locale): ?string
    {
        if (! setting('social_proof.show_place', true)) {
            return null;
        }
        $city = $billing['district'] ?? $billing['city'] ?? $billing['state'] ?? null;
        if (filled($city)) {
            return Str::limit(Str::title((string) $city), 40, '');
        }
        $country = strtoupper((string) ($billing['country'] ?? ''));

        return $country && $country !== 'BD' && class_exists(\Locale::class) ? (\Locale::getDisplayRegion('-'.$country, $locale) ?: null) : null;
    }
}
