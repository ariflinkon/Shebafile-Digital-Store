<?php

namespace App\Filament\Resources\BlocklistEntries\Pages;

use App\Filament\Resources\BlocklistEntries\BlocklistEntryResource;
use Filament\Resources\Pages\EditRecord;

class EditBlocklistEntry extends EditRecord
{
    protected static string $resource = BlocklistEntryResource::class;
}
