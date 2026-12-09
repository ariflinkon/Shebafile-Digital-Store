<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A license tier / version of a product, e.g. "Single site", "5 sites". */
class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'name', 'sku', 'regular_price', 'sale_price', 'activation_limit', 'is_default', 'is_active', 'sort'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'regular_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function price(): float
    {
        return $this->sale_price !== null && (float) $this->sale_price < (float) $this->regular_price
            ? (float) $this->sale_price
            : (float) $this->regular_price;
    }
}
