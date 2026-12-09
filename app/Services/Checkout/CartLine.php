<?php

namespace App\Services\Checkout;

use App\Models\Product;
use App\Models\ProductVariant;

final class CartLine
{
    public function __construct(
        public readonly Product $product,
        public readonly int $quantity,
        public readonly float $unitPrice,
        public readonly string $kind = 'product', // product | order_bump
        public readonly ?ProductVariant $variant = null,
    ) {}

    /** Cart key: "12" or "12:3" (product 12, variant 3). */
    public function key(): string
    {
        return $this->product->id.($this->variant ? ':'.$this->variant->id : '');
    }

    /** Product name with the variant, e.g. "Theme (5 sites)". */
    public function name(?string $locale = null): string
    {
        $name = t($this->product->name, $locale);

        return $this->variant ? $name.' ('.t($this->variant->name, $locale).')' : $name;
    }

    public function total(): float
    {
        return round($this->unitPrice * $this->quantity, 2);
    }
}
