<?php

namespace App\Filament\Resources\Licenses\Pages;

use App\Filament\Resources\Licenses\LicenseResource;
use Filament\Resources\Pages\EditRecord;

class EditLicense extends EditRecord
{
    protected static string $resource = LicenseResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // A license switched on by hand stays on even if the order status changes back and forth.
        if (($data['status'] ?? null) === 'active') {
            $data['revoke_reason'] = null;
        } elseif (($data['status'] ?? null) === 'revoked' && $this->getRecord()->status !== 'revoked') {
            $data['revoke_reason'] = 'admin';
        }

        return $data;
    }
}
