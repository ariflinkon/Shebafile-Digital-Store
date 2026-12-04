<?php

namespace App\Services\Checkout;

use App\Models\Product;

final class CartLine
{
    public function __construct(
        public readonly Product $product,
        public readonly int $quantity,
        public readonly float $unitPrice,
        public readonly string $kind = 'product', // product | order_bump
    ) {}

    public function total(): float
    {
        return round($this->unitPrice * $this->quantity, 2);
    }
}
