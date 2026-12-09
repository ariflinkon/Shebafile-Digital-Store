<?php

namespace App\Console\Commands;

use App\Services\System\DatabaseBackup;
use Illuminate\Console\Command;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'shebafile:backup {--keep=7 : How many backups to keep}';

    protected $description = 'Back up the database to storage/app/private/backups (runs daily from the scheduler)';

    public function handle(DatabaseBackup $backup): int
    {
        $file = $backup->create();
        $removed = $backup->prune((int) $this->option('keep'));
        $this->info("Saved {$file}".($removed ? ", removed {$removed} old backup(s)" : ''));

        return self::SUCCESS;
    }
}
