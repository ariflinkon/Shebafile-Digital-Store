<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired exactly once, when an order's payment is confirmed (or a free order is placed).
 * Delivery e-mails, licenses, course access, the Purchase pixel/CAPI event and
 * marketing automations hang off this event.
 */
class OrderPaid
{
    use Dispatchable, SerializesModels;

    public function __construct(public Order $order) {}
}
