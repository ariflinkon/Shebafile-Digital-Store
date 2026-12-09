<?php

namespace App\Console\Commands;

use App\Services\Affiliates\AffiliateService;
use Illuminate\Console\Command;

class ApproveCommissionsCommand extends Command
{
    protected $signature = 'affiliates:approve-due';

    protected $description = 'Approve affiliate commissions whose refund window has passed';

    public function handle(AffiliateService $affiliates): int
    {
        $this->info('Approved '.$affiliates->approveDue().' commission(s).');

        return self::SUCCESS;
    }
}
