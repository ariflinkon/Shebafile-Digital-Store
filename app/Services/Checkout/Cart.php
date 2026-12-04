<?php

namespace App\Services\Checkout;

use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\Product;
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

    public function add(Product $product, int $quantity = 1): void
    {
        $state = $this->state();
        $quantity = $product->sold_individually ? 1 : max(1, min(99, ($state['items'][$product->id] ?? 0) + $quantity));
        $state['items'][$product->id] = $quantity;
        $this->put($state);
    }

    /**
     * Inline checkout on a product page buys that product alone: the cart temporarily holds only it.
     * Returns the previous cart so restore() can put the rest back afterwards.
     */
    public function only(Product $product): array
    {
        $before = $this->state();
        $this->put(['items' => [$product->id => 1], 'coupon' => null]);

        return $before;
    }

    /** Puts a cart saved by only() back, minus a product that has just been ordered. */
    public function restore(array $state, ?int $ordered = null): void
    {
        if ($ordered !== null) {
            unset($state['items'][$ordered]);
        }
        $state['items'] ? $this->put($state) : $this->clear();
    }

    public function remove(int $productId): void
    {
        $state = $this->state();
        unset($state['items'][$productId]);
        $this->put($state);
    }

    public function has(int $productId): bool
    {
        return isset($this->state()['items'][$productId]);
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

        return Product::query()->live()->whereIn('id', array_keys($items))->get()
            ->map(fn (Product $p) => new CartLine($p, $items[$p->id], $p->price()))
            ->values();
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
     * "order_bump", at their special price.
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

        return Product::query()
            ->join('product_relations', 'product_relations.related_product_id', '=', 'products.id')
            ->whereIn('product_relations.product_id', $inCart)
            ->where('product_relations.type', 'order_bump')
            ->whereNotIn('products.id', $inCart)
            ->live()
            ->orderBy('product_relations.sort')
            ->get(['products.*', 'product_relations.special_price as bump_price'])
            ->unique('id')
            ->map(fn (Product $p) => new CartLine($p, 1, $p->bump_price !== null ? (float) $p->bump_price : $p->price(), 'order_bump'))
            ->values();
    }
}
