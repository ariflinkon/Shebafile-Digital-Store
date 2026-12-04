<?php

namespace App\Console\Commands;

use App\Services\Outreach\SmsGateway;
use Illuminate\Console\Command;

class SmsMaintainCommand extends Command
{
    protected $signature = 'shebafile:sms-maintain';

    protected $description = 'Re-queue SMS / WhatsApp messages a sender did not report on, and expire old ones';

    public function handle(SmsGateway $sms): int
    {
        $r = $sms->maintain();
        $this->info("Outbox: {$r['released']} put back in the queue, {$r['expired']} expired");

        return self::SUCCESS;
    }
}
