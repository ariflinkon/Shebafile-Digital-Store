<?php

namespace App\Console\Commands;

use App\Services\Support\TicketService;
use Illuminate\Console\Command;

class CloseStaleTicketsCommand extends Command
{
    protected $signature = 'support:close-stale';

    protected $description = 'Close answered support tickets the customer did not reply to (Settings → Support tickets)';

    public function handle(TicketService $tickets): int
    {
        $count = $tickets->closeStale((int) setting('support.auto_close_days', 7));
        $this->info("Closed {$count} ticket(s).");

        return self::SUCCESS;
    }
}
