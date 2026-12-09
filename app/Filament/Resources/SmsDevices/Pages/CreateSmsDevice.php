<?php

namespace App\Filament\Resources\SmsDevices\Pages;

use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSmsDevice extends CreateRecord
{
    protected static string $resource = SmsDeviceResource::class;

    /** A WhatsApp number goes straight to its page, where "Link WhatsApp" shows the QR. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
