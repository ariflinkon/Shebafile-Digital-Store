<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Services\Outreach\SmsGateway;

/** Outreach reports: a paid order credits the SMS / WhatsApp messages the buyer got in the last 7 days. */
class CreditOutreachPurchase
{
    public function handle(OrderPaid $event): void
    {
        if ($event->order->created_via !== 'import') {
            app(SmsGateway::class)->creditPurchase($event->order);
        }
    }
}
