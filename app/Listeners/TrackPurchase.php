<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Services\Tracking\Identity;
use App\Services\Tracking\Tracker;

/**
 * Purchase goes out exactly once per order, from the server, when the payment is
 * confirmed (OrderPaid fires once). The thank-you page sends the browser copy with
 * the same event id. Free orders count as a Lead instead.
 */
class TrackPurchase
{
    public function __construct(protected Tracker $tracker) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        if ($order->created_via === 'import') {
            return;
        }

        if ((float) $order->total > 0) {
            $this->tracker->track('Purchase', Tracker::orderData($order), Tracker::purchaseEventId($order),
                Identity::fromOrder($order), $order, browser: false);
        } else {
            $this->tracker->track('Lead', Tracker::orderData($order), 'lead-'.$order->number,
                Identity::fromOrder($order), $order, browser: false);
        }
    }
}
