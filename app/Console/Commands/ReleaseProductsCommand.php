<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Product;
use App\Models\WaitlistEntry;
use App\Notifications\WaitlistAvailable;
use App\Services\Delivery\DeliveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Runs every 10 minutes:
 *  - pre-orders whose release date has come: the buyers get their delivery e-mail (files unlock by themselves);
 *  - waitlists of products that can now be bought: one "now available" e-mail each.
 */
class ReleaseProductsCommand extends Command
{
    protected $signature = 'shebafile:release-products';

    protected $description = 'Deliver released pre-orders and e-mail waitlists of products that became available';

    public function handle(DeliveryService $delivery): int
    {
        $released = 0;
        Product::query()->where('is_preorder', true)->whereNotNull('available_at')->where('available_at', '<=', now())
            ->each(function (Product $product) use ($delivery, &$released) {
                $product->forceFill(['is_preorder' => false])->saveQuietly();
                Order::query()->paid()->whereHas('items', fn ($query) => $query->where('product_id', $product->id))
                    ->each(function (Order $order) use ($delivery) {
                        $delivery->sendDeliveryEmail($order, now: false);
                    });
                $released++;
            });

        $sent = 0;
        $productIds = WaitlistEntry::query()->waiting()->distinct()->pluck('product_id');
        foreach (Product::query()->whereKey($productIds)->get() as $product) {
            if (! $product->isPurchasable() || $product->isAwaitingRelease()) {
                continue;
            }
            WaitlistEntry::query()->waiting()->where('product_id', $product->id)->with('product')
                ->chunkById(200, function ($entries) use (&$sent) {
                    foreach ($entries as $entry) {
                        Notification::route('mail', $entry->email)->notify(new WaitlistAvailable($entry));
                        $entry->forceFill(['notified_at' => now()])->save();
                        $sent++;
                    }
                });
        }

        $this->info("Released {$released} pre-order(s); e-mailed {$sent} waitlist entr".($sent === 1 ? 'y' : 'ies').'.');

        return self::SUCCESS;
    }
}
