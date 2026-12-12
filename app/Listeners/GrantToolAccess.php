<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Services\Tools\ToolService;

class GrantToolAccess
{
    public function __construct(protected ToolService $tools) {}

    public function handle(OrderPaid $event): void
    {
        $this->tools->grantForOrder($event->order);
    }
}
