<?php

namespace App\Filament\Pages\Settings;

use App\Services\Delivery\GoogleDrive;
use BackedEnum;
use Filament\Forms\Components\Textarea;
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
        $drive = app(GoogleDrive::class);

        return [
            Section::make(__('Private Google Drive links'))->collapsible()
                ->description(__('Products whose Drive file is switched to "private" are shared only with the buyer\'s e-mail after payment, and the access is removed on refund or expiry.'))
                ->schema([
                    Textarea::make('drive_service_account')->label(__('Google service account key (JSON)'))->rows(4)
                        ->helperText(fn () => static::secretHint('drive_service_account').' '.($drive->configured()
                            ? __('Connected as :email. Share each private Drive file or folder with this e-mail as Editor.', ['email' => $drive->accountEmail()])
                            : __('Google Cloud console → IAM → Service accounts → create one → Keys → Add key → JSON. Enable the Google Drive API for the project, then paste the whole file here.')))
                        ->rule(fn () => fn ($attribute, $value, $fail) => blank($value) || (is_array($j = json_decode($value, true)) && filled($j['client_email'] ?? null) && filled($j['private_key'] ?? null))
                            ? null : $fail(__('Paste the whole JSON key file (it has client_email and private_key).'))),
                ]),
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
