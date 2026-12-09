<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * The right to download one purchased product. Created when an order is paid,
 * revoked when it is refunded or cancelled, restored when it is completed again.
 */
class Entitlement extends Model
{
    protected $fillable = [
        'order_id', 'order_item_id', 'product_id', 'user_id', 'email', 'download_limit', 'downloads_used',
        'expires_at', 'revoked_at', 'revoke_reason', 'last_downloaded_at', 'source',
    ];

    protected $attributes = ['downloads_used' => 0, 'source' => 'order'];

    protected function casts(): array
    {
        return [
            'download_limit' => 'integer',
            'downloads_used' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_downloaded_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DownloadLog::class)->latest('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Orders of this customer: by account, or by e-mail for purchases made before the account existed. */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        // E-mail matching only for verified addresses, so nobody can claim someone else's purchases.
        return $query->where(fn (Builder $q) => $q->where('user_id', $user->getKey())
            ->when($user->hasVerifiedEmail(), fn (Builder $q) => $q
                ->orWhere(fn (Builder $q) => $q->whereNull('user_id')->where('email', mb_strtolower($user->email)))));
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isLimitReached(): bool
    {
        return $this->download_limit !== null && $this->downloads_used >= $this->download_limit;
    }

    public function remainingDownloads(): ?int
    {
        return $this->download_limit === null ? null : max(0, $this->download_limit - $this->downloads_used);
    }

    /** Why the customer cannot download, or null when they can. */
    /**
     * Files this buyer can download: the product's active files that are for every tier, plus the files of the tier they bought.
     *
     * @return Collection<int, ProductFile>
     */
    public function files(): Collection
    {
        $variantId = $this->order_item_id ? $this->loadMissing('orderItem')->orderItem?->variant_id : null;

        return $this->loadMissing('product.activeFiles')->product?->activeFiles
            ->filter(fn (ProductFile $file) => $file->variant_id === null || $file->variant_id === $variantId)->values() ?? collect();
    }

    public function blockReason(): ?string
    {
        return match (true) {
            $this->isRevoked() => 'revoked',
            $this->isExpired() => 'expired',
            $this->isLimitReached() => 'limit',
            $this->loadMissing('product')->product?->isAwaitingRelease() => 'preorder',
            default => null,
        };
    }

    public function canDownload(): bool
    {
        return $this->blockReason() === null;
    }

    /** Short-lived signed link to one file. Links in e-mails go to the order's download page instead. */
    public function fileUrl(ProductFile $file): string
    {
        return URL::temporarySignedRoute('download.file', now()->addMinutes((int) setting('delivery.file_link_minutes', 60)), [
            'entitlement' => $this->getKey(),
            'file' => $file->getKey(),
        ]);
    }
}
