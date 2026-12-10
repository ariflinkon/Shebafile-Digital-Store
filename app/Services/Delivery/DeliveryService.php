<?php

namespace App\Services\Delivery;

use App\Events\OrderPaid;
use App\Models\Entitlement;
use App\Models\License;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Notifications\OrderDelivery;
use App\Notifications\ProductUpdated;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Everything that happens to a customer's access after payment:
 * download rights, license keys, the delivery e-mail, and taking access
 * away again when an order is refunded or cancelled.
 */
class DeliveryService
{
    /** Create (or restore) download rights and licenses for a paid order. Safe to run any number of times. */
    public function grant(Order $order, ?CarbonInterface $from = null): int
    {
        if (! $order->isPaid()) {
            return 0;
        }

        $order->loadMissing(['items.product.bundleProducts', 'items.variant']);
        $from = CarbonImmutable::make($from ?? $order->paid_at ?? $order->created_at ?? now());
        $source = $order->created_via === 'import' ? 'import' : 'order';
        $created = 0;

        DB::transaction(function () use ($order, $from, $source, &$created) {
            foreach ($order->items as $item) {
                // Everything a membership pass includes ends when the pass ends.
                $passExpiry = $item->product?->type === 'membership' ? $this->expiry($item->product, $from) : false;
                foreach ($this->productsFor($item) as $product) {
                    $entitlement = Entitlement::query()->firstOrNew(['order_item_id' => $item->id, 'product_id' => $product->id]);

                    if (! $entitlement->exists) {
                        $entitlement->fill([
                            'order_id' => $order->id,
                            'user_id' => $order->user_id,
                            'email' => $order->customer_email ? mb_strtolower($order->customer_email) : null,
                            'download_limit' => $product->download_limit,
                            'expires_at' => $passExpiry === false ? $this->expiry($product, $from) : $passExpiry,
                            'source' => $source,
                        ])->save();
                        $created++;
                    } elseif ($entitlement->revoked_at && $this->isStatusReason($entitlement->revoke_reason)) {
                        // Order was refunded/cancelled earlier and is paid again: give access back.
                        $entitlement->update(['revoked_at' => null, 'revoke_reason' => null]);
                    }

                    if ($product->has_license) {
                        $this->issueLicenses($order, $item, $product, $entitlement, $from);
                    }
                }
            }
            // Private Google Drive files: share them with the buyer's e-mail (queued, after commit).
            // Imported orders never trigger Google's invitation e-mail.
            app(DriveAccess::class)->grantFor($order->entitlements()->whereNull('revoked_at')->get(), notifyFallback: $order->created_via !== 'import');
        });

        return $created;
    }

    /** Take access away (refund, cancellation …). Admin revokes are not undone by a later status change. */
    public function revoke(Order $order, string $reason): void
    {
        $ids = $order->entitlements()->whereNull('revoked_at')->pluck('id');
        $order->entitlements()->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => $reason]);
        app(DriveAccess::class)->revokeFor($ids);
        $order->licenses()->where('status', 'active')->update(['status' => 'revoked', 'revoke_reason' => $reason]);
    }

    /** Called whenever an order is saved. Keeps access in step with the order status. */
    public function statusChanged(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        $wasPaid = in_array($order->getOriginal('status'), Order::PAID_STATUSES, true);

        if ($order->isPaid() && ! $wasPaid) {
            if ($order->wasChanged('paid_at')) {
                return; // PaymentService::markPaid → OrderPaid does the delivery
            }
            if ($order->paid_at === null) {
                // Marked paid by hand (e.g. confirmed a payment with the customer): treat as a new payment.
                $order->forceFill(['paid_at' => now()])->saveQuietly();
                if ($order->created_via !== 'import') {
                    DB::afterCommit(fn () => OrderPaid::dispatch($order->fresh()));

                    return;
                }
            }
            $this->grant($order);
        } elseif ($wasPaid && ! $order->isPaid()) {
            $this->revoke($order, $order->status);
        }
    }

    /** Queue the "your files are ready" e-mail. Returns false when there is nobody to send to. */
    public function sendDeliveryEmail(Order $order): bool
    {
        if (blank($order->customer_email)) {
            return false;
        }

        Notification::route('mail', [$order->customer_email => $order->customer_name ?: $order->customer_email])
            ->notify((new OrderDelivery($order))->locale($order->locale ?: config('app.locale')));

        return true;
    }

    /** E-mail everyone who can still download the product (one e-mail per address). Returns how many were queued. */
    public function notifyUpdate(Product $product, ?string $message = null): int
    {
        $sent = [];

        Entitlement::query()->active()->where('product_id', $product->id)->whereNotNull('email')
            ->with('order:id,number,customer_name,customer_email,locale,status')
            ->chunkById(200, function ($chunk) use ($product, $message, &$sent) {
                foreach ($chunk as $entitlement) {
                    $order = $entitlement->order;
                    if (! $order || ! $order->isPaid() || isset($sent[$entitlement->email])) {
                        continue;
                    }
                    $sent[$entitlement->email] = true;
                    Notification::route('mail', $entitlement->email)
                        ->notify((new ProductUpdated($product, $order, $message))->locale($order->locale ?: config('app.locale')));
                }
            });

        return count($sent);
    }

    /** Link in e-mails: the order's download page, valid for some days. Files behind it use short-lived links. */
    public function downloadsUrl(Order $order): string
    {
        return URL::temporarySignedRoute('order.downloads', now()->addDays((int) setting('delivery.order_link_days', 30)), [
            'order' => $order->number,
        ]);
    }

    /** Entitlements of an order with what the customer needs to see them. */
    public function entitlementsFor(Order $order): Collection
    {
        return $order->entitlements()->with(['product.activeFiles'])->orderBy('id')->get();
    }

    /** @return Collection<int, Product> */
    protected function productsFor(OrderItem $item): Collection
    {
        $product = $item->product;
        if (! $product || $product->type === 'gift_card') {
            return collect(); // gift cards are delivered as codes (GiftCardService), not downloads
        }

        // A bundle gives access to itself (it may carry its own files) and to every product in it;
        // a membership pass to every product it includes (chosen products, categories, or the whole store).
        return match ($product->type) {
            'bundle' => collect([$product])->merge($product->bundleProducts)->unique('id'),
            'membership' => collect([$product])->merge($product->membershipProducts())->unique('id'),
            default => collect([$product]),
        };
    }

    protected function expiry(Product $product, CarbonImmutable $from): ?CarbonImmutable
    {
        $days = collect([
            $product->download_expiry_days,
            $product->access_type === 'limited' ? $product->access_days : null,
        ])->filter()->min();

        return $days ? $from->addDays((int) $days) : null;
    }

    protected function issueLicenses(Order $order, OrderItem $item, Product $product, Entitlement $entitlement, CarbonImmutable $from): void
    {
        $existing = License::query()->where('order_item_id', $item->id)->where('product_id', $product->id)->get();

        foreach ($existing as $license) {
            if ($license->status === 'revoked' && $this->isStatusReason($license->revoke_reason)) {
                $license->update(['status' => 'active', 'revoke_reason' => null]);
            }
        }

        $needed = max(1, (int) $item->quantity) - $existing->count();
        for ($i = 0; $i < $needed; $i++) {
            License::create([
                'key' => License::generateKey(),
                'product_id' => $product->id,
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'entitlement_id' => $entitlement->id,
                'user_id' => $order->user_id,
                'email' => $order->customer_email ? mb_strtolower($order->customer_email) : null,
                'activation_limit' => $item->variant?->activation_limit ?? $product->license_activation_limit,
                'expires_at' => $product->license_validity_days ? $from->addDays($product->license_validity_days) : null,
            ]);
        }
    }

    /** Revokes caused by an order status (as opposed to an admin decision). */
    protected function isStatusReason(?string $reason): bool
    {
        return in_array($reason, array_diff(Order::STATUSES, Order::PAID_STATUSES), true);
    }
}
