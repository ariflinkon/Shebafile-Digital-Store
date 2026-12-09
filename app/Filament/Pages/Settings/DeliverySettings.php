<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

class DeliverySettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?string $slug = 'settings/delivery';

    protected static ?int $navigationSort = 9;

    public static function group(): string
    {
        return 'delivery';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.delivery');
    }

    public function getTitle(): string
    {
        return __('admin.settings.delivery');
    }

    protected function fields(): array
    {
        return [
            Section::make()->columns(2)->description(__('Files are delivered by e-mail only. Download limits and expiry are set on each product.'))->schema([
                Toggle::make('send_email')->label(__('E-mail the download link after payment'))->columnSpanFull(),
                TextInput::make('order_link_days')->label(__('Download link in the e-mail works for (days)'))
                    ->helperText(__('Customers can ask for a fresh link, or find everything in their account.'))
                    ->numeric()->minValue(1)->maxValue(365)->required(),
                TextInput::make('file_link_minutes')->label(__('Each file link works for (minutes)'))
                    ->numeric()->minValue(5)->maxValue(1440)->required(),
                TextInput::make('license_prefix')->label(__('License key prefix'))->maxLength(8)->alphaNum()->required(),
            ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        foreach (['order_link_days', 'file_link_minutes'] as $key) {
            $data[$key] = (int) $data[$key];
        }
        $data['license_prefix'] = strtoupper($data['license_prefix']);

        return $data;
    }
}
