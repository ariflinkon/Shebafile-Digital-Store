<?php

namespace App\Filament\Resources\BlocklistEntries\Pages;

use App\Filament\Resources\BlocklistEntries\BlocklistEntryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBlocklistEntry extends CreateRecord
{
    protected static string $resource = BlocklistEntryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth('admin')->id();

        return $data;
    }

    /** After saving a new record, go back to the list (not the edit page). */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
