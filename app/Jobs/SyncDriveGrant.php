<?php

namespace App\Jobs;

use App\Models\DriveGrant;
use App\Services\Delivery\GoogleDrive;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Gives (or takes back) one buyer's view access to a private Drive file. Retries with back-off. */
class SyncDriveGrant implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 300, 1800, 7200];

    public function __construct(public int $grantId, public bool $revoke = false, public bool $notifyFallback = true) {}

    public function handle(GoogleDrive $drive): void
    {
        $grant = DriveGrant::query()->find($this->grantId);
        if (! $grant) {
            return;
        }
        $grant->increment('attempts');

        try {
            if ($this->revoke) {
                if ($grant->permission_id) {
                    $drive->revoke($grant->drive_id, $grant->permission_id);
                }
                $grant->update(['status' => 'revoked', 'error' => null]);

                return;
            }
            if ($grant->status === 'granted') {
                return;
            }
            $grant->update(['permission_id' => $drive->grant($grant->drive_id, $grant->email, $this->notifyFallback), 'status' => 'granted', 'error' => null]);
        } catch (Throwable $e) {
            $grant->update(['status' => $this->revoke ? $grant->status : 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
            throw $e; // let the queue retry
        }
    }
}
