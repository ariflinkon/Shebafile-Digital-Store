<?php

namespace App\Filament\Resources\SmsDevices\Pages;

use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSmsDevice extends EditRecord
{
    protected static string $resource = SmsDeviceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SmsDeviceResource::linkAction(),
            SmsDeviceResource::pairAction()->visible(fn () => $this->record->channel === 'sms' || ! $this->record->runs_here),
            DeleteAction::make(),
        ];
    }
}
