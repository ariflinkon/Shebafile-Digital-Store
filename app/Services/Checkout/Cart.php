<?php

namespace App\Services\Checkout;

use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;

/**
 * The cart lives in the session (no database writes while browsing: fast on shared hosting).
 * Prices are always read fresh from the products, in BDT.
 */
class Cart
{
    protected const KEY = 'cart';

    public function __construct(protected Session $session) {}

    /** @return array{items: array<int, int>, coupon: ?string, gift_card: ?string} */
    protected function state(): array
    {
        return $this->session->get(self::KEY, []) + ['items' => [], 'coupon' => null, 'gift_card' => null];
    }

    protected function put(array $state): void
    {
        $this->session->put(self::KEY, $state);
    }

    /** Products with variants (license tiers) always go in with one: the chosen one, else the default. */
    public function add(Product $product, int $quantity = 1, ?ProductVariant $variant = null): void
    {
        $variant ??= $product->defaultVariant();
        $state = $this->state();
        $key = $product->id.($variant ? ':'.$variant->id : '');
        // One tier of a product at a time: picking another tier replaces the old one.
        foreach (array_keys($state['items']) as $existing) {
            if ((int) explode(':', (string) $existing)[0] === $product->id && (string) $existing !== $key) {
                unset($state['items'][$existing]);
            }
        }
        $quantity = $product->sold_individually ? 1 : max(1, min(99, ($state['items'][$key] ?? 0) + $quantity));
        $state['items'][$key] = $quantity;
        $this->put($state);
    }

    /**
     * Inline checkout on a product page buys that product alone: the cart temporarily holds only it
     * (in the chosen price tier, else the default one). Returns the previous cart so restore() can put the rest back.
     */
    public function only(Product $product, ?ProductVariant $variant = null): array
    {
        $before = $this->state();
        $variant ??= $product->defaultVariant();
        $this->put(['items' => [$product->id.($variant ? ':'.$variant->id : '') => 1], 'coupon' => null]);

        return $before;
    }

    /** Puts a cart saved by only() back, minus a product (any tier) that has just been ordered. */
    public function restore(array $state, ?int $ordered = null): void
    {
        if ($ordered !== null) {
            foreach (array_keys($state['items'] ?? []) as $key) {
                if ((int) explode(':', (string) $key)[0] === $ordered) {
                    unset($state['items'][$key]);
                }
            }
        }
        ! empty($state['items']) ? $this->put($state) : $this->clear();
    }

    /** Remove a product (every tier of it). */
    public function remove(int $productId): void
    {
        $state = $this->state();
        foreach (array_keys($state['items']) as $key) {
            if ((int) explode(':', (string) $key)[0] === $productId) {
                unset($state['items'][$key]);
            }
        }
        $this->put($state);
    }

    public function has(int $productId): bool
    {
        foreach (array_keys($this->state()['items']) as $key) {
            if ((int) explode(':', (string) $key)[0] === $productId) {
                return true;
            }
        }

        return false;
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }

    public function isEmpty(): bool
    {
        return $this->lines()->isEmpty();
    }

    public function count(): int
    {
        return (int) array_sum($this->state()['items']);
    }

    /** @return Collection<int, CartLine> only products that can still be bought */
    public function lines(): Collection
    {
        $items = $this->state()['items'];
        if (! $items) {
            return collect();
        }

        $parsed = [];
        foreach ($items as $key => $quantity) {
            [$productId, $variantId] = array_map('intval', explode(':', (string) $key)) + [1 => 0];
            $parsed[] = [$productId, $variantId ?: null, (int) $quantity];
        }
        $products = Product::query()->live()->with(['variants' => fn ($query) => $query->where('is_active', true)])
            ->whereIn('id', array_unique(array_column($parsed, 0)))->get()->keyBy('id');

        $lines = collect();
        foreach ($parsed as [$productId, $variantId, $quantity]) {
            $product = $products->get($productId);
            if (! $product) {
                continue;
            }
            $variant = $product->variants->isEmpty() ? null
                : ($variantId ? $product->variants->firstWhere('id', $variantId) : null) ?? $product->defaultVariant();
            if ($product->variants->isNotEmpty() && $variantId && ! $product->variants->firstWhere('id', $variantId)) {
                continue; // that tier was removed or switched off
            }
            $lines->push(new CartLine($product, $quantity, $variant ? $variant->price() : $product->price(), 'product', $variant));
        }

        return $lines->values();
    }

    public function couponCode(): ?string
    {
        return $this->state()['coupon'];
    }

    public function setCoupon(?Coupon $coupon): void
    {
        $state = $this->state();
        $state['coupon'] = $coupon?->code;
        $this->put($state);
    }

    public function giftCardCode(): ?string
    {
        return $this->state()['gift_card'];
    }

    public function setGiftCard(?GiftCard $card): void
    {
        $state = $this->state();
        $state['gift_card'] = $card?->code;
        $this->put($state);
    }

    public function subtotal(): float
    {
        return round($this->lines()->sum(fn (CartLine $l) => $l->total()), 2);
    }

    /**
     * Order bumps offered for what is in the cart: product_relations of type
     * "order_bump" or "frequently_bought", at their special price.
     *
     * @return Collection<int, CartLine>
     */
    public function bumps(): Collection
    {
        $lines = $this->lines();
        if ($lines->isEmpty()) {
            return collect();
        }

        $inCart = $lines->map(fn (CartLine $l) => $l->product->id)->all();
        // Bumps are simple add-ons: products with tiers are never offered as a bump.

        return Product::query()
            ->join('product_relations', 'product_relations.related_product_id', '=', 'products.id')
            ->whereIn('product_relations.product_id', $inCart)
            ->whereIn('product_relations.type', ['order_bump', 'frequently_bought'])
            ->whereNotIn('products.id', $inCart)
            ->whereDoesntHave('variants', fn ($query) => $query->where('is_active', true))
            ->live()
            ->orderBy('product_relations.sort')
            ->get(['products.*', 'product_relations.special_price as bump_price'])
            ->unique('id')
            ->map(fn (Product $p) => new CartLine($p, 1, $p->bump_price !== null ? (float) $p->bump_price : $p->price(), 'order_bump'))
            ->values();
    }
}
