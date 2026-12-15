<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

class GeneralSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $slug = 'settings/general';

    protected static ?int $navigationSort = 1;

    public static function group(): string
    {
        return 'general';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.general');
    }

    public function getTitle(): string
    {
        return __('admin.settings.general');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Brand'))->columns(2)->schema([
                TextInput::make('site_name.bn')->label(__('Site name (বাংলা)'))->required(),
                TextInput::make('site_name.en')->label(__('Site name (English)'))->required(),
                TextInput::make('tagline.bn')->label(__('Tagline (বাংলা)')),
                TextInput::make('tagline.en')->label(__('Tagline (English)')),
                FileUpload::make('logo')->label(__('Logo'))->image()->disk('uploads')->directory('brand')->imageEditor(),
                FileUpload::make('favicon')->label(__('Favicon'))->image()->disk('uploads')->directory('brand'),
            ]),
            Section::make(__('Contact'))->columns(2)->schema([
                TextInput::make('support_email')->label(__('Support e-mail'))->email(),
                TextInput::make('support_phone')->label(__('Support phone'))->tel(),
                TextInput::make('whatsapp')->label(__('WhatsApp number'))->tel()->helperText(__('Number with country code, e.g. 8801XXXXXXXXX')),
                Textarea::make('address')->label(__('Address'))->rows(2)->helperText(__('Used on invoices.')),
                TextInput::make('footer_location.bn')->label(__('Footer location (বাংলা)'))->placeholder('ঢাকা, বাংলাদেশ')->maxLength(120)
                    ->helperText(__('Shown at the bottom right of every page.')),
                TextInput::make('footer_location.en')->label(__('Footer location (English)'))->placeholder('Dhaka, Bangladesh')->maxLength(120),
            ]),
            Section::make(__('Social profiles'))->columns(2)->description(__('Shown as icons in the footer. Leave empty to hide.'))->schema(
                collect(['facebook' => 'Facebook', 'youtube' => 'YouTube', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'telegram' => 'Telegram', 'x' => 'X (Twitter)'])
                    ->map(fn ($label, $key) => TextInput::make("social.$key")->label($label)->url()->maxLength(255)->placeholder('https://'))
                    ->values()->all()
            ),
            Section::make(__('Regional'))->columns(2)->schema([
                Select::make('timezone')->label(__('Timezone'))->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                    ->searchable()->default('Asia/Dhaka'),
                TextInput::make('date_format')->label(__('Date format'))->helperText(__('PHP date format, e.g. d M Y')),
            ]),
            Section::make(__('Orders'))->schema([
                TagsInput::make('admin_order_alert_emails')->label(__('New-order alert e-mails'))
                    ->placeholder('owner@shebafile.com')->nestedRecursiveRules(['email'])
                    ->helperText(__('Every paid order is e-mailed here. Leave empty for the bell only.')),
                Toggle::make('new_order_bell')->label(__('Show new orders in the admin bell (staff who can see orders)')),
                Toggle::make('order_status_emails')->label(__('E-mail customers when an order is cancelled or its payment fails'))
                    ->helperText(__('The wording is in Messaging → Order & account e-mails.')),
            ]),
            Section::make(__('Maintenance mode'))->schema([
                Toggle::make('maintenance')->label(__('Show the maintenance page to visitors'))
                    ->helperText(__('Signed-in staff still see the site. Payment callbacks keep working.')),
                Grid::make(2)->schema([
                    Textarea::make('maintenance_message.bn')->label(__('Message (বাংলা)'))->rows(2),
                    Textarea::make('maintenance_message.en')->label(__('Message (English)'))->rows(2),
                ]),
            ]),
        ];
    }
}
