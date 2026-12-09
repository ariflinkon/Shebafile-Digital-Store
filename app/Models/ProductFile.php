<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A deliverable: an uploaded file (disk + path) or an external link
 * (Google Drive, course portal …). Buyers only ever get signed, expiring links.
 */
class ProductFile extends Model
{
    protected $fillable = [
        'product_id', 'variant_id', 'name', 'version', 'disk', 'path', 'external_url', 'size', 'mime',
        'checksum', 'changelog', 'is_active', 'sort', 'released_at', 'legacy_id',
    ];

    protected $attributes = ['is_active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'changelog' => 'array',
            'is_active' => 'boolean',
            'released_at' => 'datetime',
            'size' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function isExternal(): bool
    {
        return blank($this->path) && filled($this->external_url);
    }
}
