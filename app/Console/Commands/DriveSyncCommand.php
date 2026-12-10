<?php

namespace App\Console\Commands;

use App\Jobs\SyncDriveGrant;
use App\Models\DriveGrant;
use Illuminate\Console\Command;

/** Daily: take Drive access back from expired or revoked purchases, and retry grants that failed. */
class DriveSyncCommand extends Command
{
    protected $signature = 'shebafile:drive-sync';

    protected $description = 'Revoke Google Drive access of expired purchases and retry failed grants';

    public function handle(): int
    {
        $revoked = 0;
        DriveGrant::query()->where('status', 'granted')
            ->whereHas('entitlement', fn ($q) => $q->whereNotNull('revoked_at')->orWhere('expires_at', '<=', now()))
            ->each(function (DriveGrant $grant) use (&$revoked) {
                SyncDriveGrant::dispatch($grant->id, true);
                $revoked++;
            });

        $retried = 0;
        DriveGrant::query()->where('status', 'failed')->where('attempts', '<', 15)->where('updated_at', '<=', now()->subHour())
            ->whereHas('entitlement', fn ($q) => $q->active())
            ->each(function (DriveGrant $grant) use (&$retried) {
                SyncDriveGrant::dispatch($grant->id);
                $retried++;
            });

        $this->info("Revoking {$revoked}, retrying {$retried}.");

        return self::SUCCESS;
    }
}
