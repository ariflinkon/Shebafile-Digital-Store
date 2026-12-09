<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

class SupportSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static ?string $slug = 'settings/support';

    protected static ?int $navigationSort = 15;

    public static function group(): string
    {
        return 'support';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.support');
    }

    public function getTitle(): string
    {
        return __('admin.settings.support');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Support tickets'))->columns(2)->schema([
                Toggle::make('allow_guests')->label(__('Visitors without an account can open a ticket'))->columnSpanFull()
                    ->helperText(__('They get a private link by e-mail to follow the conversation.')),
                TextInput::make('notify_email')->label(__('E-mail new tickets and customer replies to'))->email()
                    ->placeholder(fn () => setting('general.support_email')),
                TextInput::make('auto_close_days')->label(__('Close answered tickets after (days without a reply)'))
                    ->numeric()->minValue(0)->maxValue(90)->helperText(__('0 = never close automatically.')),
            ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        $data['auto_close_days'] = (int) ($data['auto_close_days'] ?? 7);

        return $data;
    }
}
