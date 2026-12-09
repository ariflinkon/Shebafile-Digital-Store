<?php

namespace App\Console\Commands;

use App\Models\Entitlement;
use App\Models\Order;
use App\Services\Delivery\DeliveryService;
use Illuminate\Console\Command;

/** Nightly: active membership passes get products added since they were bought (new products in included categories). */
class SyncMembershipsCommand extends Command
{
    protected $signature = 'shebafile:sync-memberships';

    protected $description = 'Give active members access to products added to their membership since purchase';

    public function handle(DeliveryService $delivery): int
    {
        $orderIds = Entitlement::query()
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereHas('product', fn ($query) => $query->where('type', 'membership'))
            ->distinct()->pluck('order_id');

        $granted = 0;
        Order::query()->whereKey($orderIds)->paid()->each(function (Order $order) use ($delivery, &$granted) {
            $granted += $delivery->grant($order);
        });

        $this->info("Granted {$granted} new product(s) to members.");

        return self::SUCCESS;
    }
}
