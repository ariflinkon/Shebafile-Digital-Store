<?php

namespace App\Console\Commands;

use App\Models\SmsDevice;
use App\Services\Outreach\WhatsappRunner;
use Illuminate\Console\Command;

/** Built-in WhatsApp server: the per-minute schedule keeps it ready for whatsapp-server/run.sh (docs/whatsapp-gateway-api.md). */
class WhatsappServerCommand extends Command
{
    protected $signature = 'shebafile:whatsapp {--stop : Switch the built-in servers off until the next run}';

    protected $description = 'Prepare the built-in WhatsApp servers for whatsapp-server/run.sh and report their state';

    public function handle(WhatsappRunner $runner): int
    {
        if ($this->option('stop')) {
            foreach (SmsDevice::query()->where('channel', 'whatsapp')->where('runs_here', true)->get() as $d) {
                $runner->disable($d);
                $this->line($d->name.': stopping');
            }

            return self::SUCCESS;
        }
        foreach ($runner->tick() as $id => $state) {
            $this->line("WhatsApp server #$id: $state");
        }
        $this->line('Keep-alive cron job (hPanel, every minute): '.WhatsappRunner::cronCommand());

        return self::SUCCESS;
    }
}
