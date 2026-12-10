<?php

namespace App\Models;

use App\Services\Delivery\DriveAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A deliverable: an uploaded file (disk + path) or an external link
 * (Google Drive, course portal …). Buyers only ever get signed, expiring links.
 */
class ProductFile extends Model
{
    protected $fillable = [
        'product_id', 'variant_id', 'name', 'version', 'disk', 'path', 'external_url', 'drive_private', 'size', 'mime',
        'checksum', 'changelog', 'is_active', 'sort', 'released_at', 'legacy_id',
    ];

    protected $attributes = ['is_active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'changelog' => 'array',
            'is_active' => 'boolean',
            'drive_private' => 'boolean',
            'released_at' => 'datetime',
            'size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Switched to private Drive delivery: everyone who already bought gets access (no Google e-mails).
        static::saved(function (ProductFile $file) {
            if ($file->wasChanged('drive_private') || $file->wasRecentlyCreated || $file->wasChanged('external_url')) {
                if ($file->isPrivateDrive() && $file->product_id) {
                    app(DriveAccess::class)->grantExistingBuyers($file);
                }
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /** The Google Drive file or folder id in external_url ("…/file/d/{id}/…", "…/folders/{id}", "…?id={id}"), if any. */
    public function driveId(): ?string
    {
        $url = (string) $this->external_url;
        if (! str_contains($url, 'drive.google.com') && ! str_contains($url, 'docs.google.com')) {
            return null;
        }

        return preg_match('~(?:/d/|/folders/|[?&]id=)([A-Za-z0-9_-]{10,})~', $url, $m) ? $m[1] : null;
    }

    /** Private Drive delivery: only buyers' e-mails get access (see App\Services\Delivery\GoogleDrive). */
    public function isPrivateDrive(): bool
    {
        return $this->drive_private && $this->driveId() !== null;
    }

    public function isExternal(): bool
    {
        return blank($this->path) && filled($this->external_url);
    }
}
