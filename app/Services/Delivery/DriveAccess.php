<?php

namespace App\Services\Delivery;

use App\Jobs\SyncDriveGrant;
use App\Models\DriveGrant;
use App\Models\Entitlement;
use App\Models\ProductFile;
use Illuminate\Support\Facades\DB;

/** Keeps buyers' Drive access in step with their entitlements (grant after payment, revoke on refund). */
class DriveAccess
{
    /** Queue view access for every private Drive file of these entitlements. */
    public function grantFor(iterable $entitlements, bool $notifyFallback = true): int
    {
        $queued = 0;
        foreach ($entitlements as $entitlement) {
            if (blank($entitlement->email) || $entitlement->revoked_at) {
                continue;
            }
            foreach ($this->privateFiles($entitlement) as $file) {
                $grant = DriveGrant::query()->firstOrCreate(
                    ['entitlement_id' => $entitlement->id, 'product_file_id' => $file->id],
                    ['email' => $entitlement->email, 'drive_id' => $file->driveId(), 'status' => 'pending'],
                );
                if ($grant->status !== 'granted') {
                    $grant->update(['status' => 'pending', 'drive_id' => $file->driveId()]);
                    DB::afterCommit(fn () => SyncDriveGrant::dispatch($grant->id, false, $notifyFallback));
                    $queued++;
                }
            }
        }

        return $queued;
    }

    /** Queue removal of every granted access of these entitlements. */
    public function revokeFor(iterable $entitlementIds): void
    {
        DriveGrant::query()->whereIn('entitlement_id', collect($entitlementIds)->all())->whereIn('status', ['granted', 'pending', 'failed'])
            ->each(function (DriveGrant $grant) {
                DB::afterCommit(fn () => SyncDriveGrant::dispatch($grant->id, true));
            });
    }

    /** A file was switched to private: give every current buyer access (no Google invitation e-mails). */
    public function grantExistingBuyers(ProductFile $file): int
    {
        $count = 0;
        Entitlement::query()->active()->where('product_id', $file->product_id)->whereNotNull('email')
            ->chunkById(200, function ($chunk) use (&$count) {
                $count += $this->grantFor($chunk, notifyFallback: false);
            });

        return $count;
    }

    /** @return iterable<ProductFile> */
    protected function privateFiles(Entitlement $entitlement): iterable
    {
        return ProductFile::query()->where('product_id', $entitlement->product_id)->where('is_active', true)->where('drive_private', true)
            ->get()->filter(fn (ProductFile $f) => $f->isPrivateDrive() && ($f->variant_id === null || $entitlement->files()->contains('id', $f->id)));
    }
}
