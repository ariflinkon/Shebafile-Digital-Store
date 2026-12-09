<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Delivery\DeliveryService;
use Illuminate\Console\Command;

/**
 * Gives download access (and license keys) for paid orders that do not have it
 * yet, e.g. the orders brought over from the old shop. Sends no e-mails.
 * Imported orders count their download period from today, so old customers
 * are not locked out on day one.
 */
class GrantAccessCommand extends Command
{
    protected $signature = 'shebafile:grant-access {--order=* : Only these order numbers}';

    protected $description = 'Give download access and license keys for paid orders (no e-mails)';

    public function handle(DeliveryService $delivery): int
    {
        $created = 0;
        $orders = 0;

        Order::query()->paid()
            ->when($this->option('order'), fn ($q, $numbers) => $q->whereIn('number', $numbers))
            ->with(['items.product.bundleProducts', 'items.variant'])
            ->chunkById(200, function ($chunk) use ($delivery, &$created, &$orders) {
                foreach ($chunk as $order) {
                    $created += $delivery->grant($order, $order->created_via === 'import' ? now() : null);
                    $orders++;
                }
            });

        $this->info("Checked {$orders} paid orders, gave {$created} new download rights.");

        return self::SUCCESS;
    }
}
