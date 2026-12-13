<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Marketing\AutomationRunner;
use App\Marketing\MarketingSender;
use App\Models\Automation;
use Throwable;

/**
 * "Order paid" automations with a 0-minute wait are sent the moment the payment is confirmed, without waiting for
 * cron. The same message is never sent twice: the scheduled run skips orders that already have it.
 */
class RunInstantOrderAutomations
{
    public function __construct(protected AutomationRunner $runner, protected MarketingSender $sender) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        if ($order->created_via === 'import') {
            return;
        }

        Automation::query()->where('is_active', true)->where('trigger', 'order_paid')->where('delay_minutes', 0)->with('template')->get()
            ->each(function (Automation $automation) use ($order) {
                try {
                    if (! $this->runner->matchesOrder($automation, $order)) {
                        return;
                    }
                    if ($message = $this->runner->queueFor($automation, $order)) {
                        $this->sender->deliver($message->fresh());
                    }
                } catch (Throwable $e) {
                    report($e); // a marketing message must never break the payment
                }
            });
    }
}
