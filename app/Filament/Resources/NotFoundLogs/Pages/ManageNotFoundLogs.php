<?php

namespace App\Filament\Resources\NotFoundLogs\Pages;

use App\Filament\Resources\NotFoundLogs\NotFoundLogResource;
use Filament\Resources\Pages\ManageRecords;

class ManageNotFoundLogs extends ManageRecords
{
    protected static string $resource = NotFoundLogResource::class;
}
