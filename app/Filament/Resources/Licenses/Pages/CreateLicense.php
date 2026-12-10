<?php

namespace App\Filament\Resources\Licenses\Pages;

use App\Filament\Resources\Licenses\LicenseResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateLicense extends CreateRecord
{
    protected static string $resource = LicenseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Show the key in the customer's account when the e-mail belongs to one.
        if (filled($data['email'] ?? null)) {
            $data['user_id'] = User::query()->where('email', $data['email'])->value('id');
        }

        return $data;
    }

    /** After saving a new record, go back to the list (not the edit page). */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
