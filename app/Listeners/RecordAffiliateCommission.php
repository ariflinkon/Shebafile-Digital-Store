<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Services\Affiliates\AffiliateService;

class RecordAffiliateCommission
{
    public function __construct(protected AffiliateService $affiliates) {}

    public function handle(OrderPaid $event): void
    {
        $this->affiliates->recordCommission($event->order);
    }
}
