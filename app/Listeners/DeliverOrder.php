<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Services\Delivery\DeliveryService;

/**
 * Runs right after payment (in the same request, so the thank-you page can show
 * the downloads at once). The e-mail itself is queued.
 */
class DeliverOrder
{
    public function __construct(protected DeliveryService $delivery) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        $this->delivery->grant($order);

        // Imported orders never get e-mails; their customers were served by the old shop.
        if ($order->created_via !== 'import' && setting('delivery.send_email', true) && empty(((array) $order->meta)['no_delivery_email'])) {
            $this->delivery->sendDeliveryEmail($order);
        }
    }
}
