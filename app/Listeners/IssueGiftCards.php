<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Services\GiftCards\GiftCardService;

class IssueGiftCards
{
    public function __construct(protected GiftCardService $giftCards) {}

    public function handle(OrderPaid $event): void
    {
        $this->giftCards->issueForOrder($event->order);
    }
}
