<?php

namespace App\Filament\Resources\SmsDevices\Pages;

use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use App\Models\SmsDevice;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListSmsDevices extends ListRecords
{
    protected static string $resource = SmsDeviceResource::class;

    public function getTabs(): array
    {
        $count = fn (?string $channel) => SmsDevice::when($channel, fn ($q) => $q->where('channel', $channel))->count();

        return [
            'all' => Tab::make('All')->badge($count(null)),
            'whatsapp' => Tab::make('WhatsApp')->icon('heroicon-o-chat-bubble-left-right')->badge($count('whatsapp'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('channel', 'whatsapp')),
            'sms' => Tab::make('SMS phones')->icon('heroicon-o-device-phone-mobile')->badge($count('sms'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('channel', 'sms')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add WhatsApp number')->url(fn () => SmsDeviceResource::getUrl('create', ['tab' => 'whatsapp'])),
            CreateAction::make('addPhone')->label('Add SMS phone')->color('gray')->url(fn () => SmsDeviceResource::getUrl('create', ['tab' => 'sms'])),
        ];
    }
}
