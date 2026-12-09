<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Models\User;
use App\Services\Integrations\Payloads;
use Illuminate\Auth\Events\Registered;

/** order.paid and customer.created for connected tools. */
class SendStoreWebhooks
{
    public function handleOrderPaid(OrderPaid $event): void
    {
        if ($event->order->created_via !== 'import') {
            webhook('order.paid', fn () => Payloads::order($event->order));
        }
    }

    public function handleRegistered(Registered $event): void
    {
        if ($event->user instanceof User && $event->user->source !== 'import') {
            webhook('customer.created', fn () => Payloads::customer($event->user));
        }
    }
}
