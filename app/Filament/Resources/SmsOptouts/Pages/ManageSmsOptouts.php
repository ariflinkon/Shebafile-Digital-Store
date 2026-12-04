<?php

namespace App\Filament\Resources\SmsOptouts\Pages;

use App\Filament\Resources\SmsOptouts\SmsOptoutResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSmsOptouts extends ManageRecords
{
    protected static string $resource = SmsOptoutResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data) => $data + ['source' => 'admin'])];
    }
}
