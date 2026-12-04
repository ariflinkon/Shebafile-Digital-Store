<?php

namespace App\Console\Commands;

use App\Marketing\AutomationRunner;
use App\Marketing\CampaignSender;
use App\Models\Campaign;
use Illuminate\Console\Command;

class MarketingDispatchCommand extends Command
{
    protected $signature = 'marketing:dispatch';

    protected $description = 'Start scheduled campaigns, run automations and close finished campaigns (runs from the scheduler)';

    public function handle(CampaignSender $campaigns, AutomationRunner $automations): int
    {
        Campaign::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->get()
            ->each(fn (Campaign $campaign) => $this->line($campaign->name.': '.$campaigns->start($campaign).' queued'));

        Campaign::query()->where('status', 'sending')->get()->each(fn (Campaign $campaign) => $campaigns->finishIfDone($campaign));

        foreach ($automations->run() as $id => $count) {
            if ($count) {
                $this->line("automation #{$id}: {$count} queued");
            }
        }

        return self::SUCCESS;
    }
}
