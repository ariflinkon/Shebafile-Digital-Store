<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;

/** Cancels orders left unpaid longer than Settings → Checkout allows (default 24 h). Hourly. */
class ExpirePendingOrdersCommand extends Command
{
    protected $signature = 'orders:expire-pending';

    protected $description = 'Cancel orders that stayed unpaid too long';

    public function handle(): int
    {
        $hours = max(1, (int) setting('checkout.pending_expiry_hours', 24));
        $count = 0;

        Order::query()
            ->where('status', 'pending')
            ->where('created_via', '!=', 'import')
            ->where('created_at', '<', now()->subHours($hours))
            ->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', ['success']))
            ->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', ['initiated', 'pending'])->where('created_at', '>', now()->subHours(2)))
            ->chunkById(100, function ($orders) use (&$count) {
                foreach ($orders as $order) {
                    $order->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
                    $order->addNote(__('checkout.note_expired'), system: true);
                    $count++;
                }
            });

        $this->info("Cancelled {$count} unpaid orders.");

        return self::SUCCESS;
    }
}
