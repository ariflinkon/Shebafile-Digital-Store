<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;

/** Sending speed, quiet hours, opt-in. SMS / WhatsApp senders have their own page (Settings → SMS & WhatsApp). */
class MarketingSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $slug = 'settings/marketing';

    protected static ?int $navigationSort = 12;

    public static function group(): string
    {
        return 'marketing';
    }

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.marketing');
    }

    public function getTitle(): string
    {
        return __('admin.settings.marketing');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Sending'))->columns(2)->schema([
                TextInput::make('sends_per_minute')->label(__('Campaign messages per minute'))->numeric()->minValue(1)->maxValue(1000)
                    ->helperText(__('Hostinger allows a limited number of e-mails per hour; keep this modest.')),
                TextInput::make('utm_source')->label('utm_source')->maxLength(40),
                Select::make('quiet_start')->label(__('No marketing SMS / WhatsApp from'))->options(self::hours())->native(false),
                Select::make('quiet_end')->label(__('until'))->options(self::hours())->native(false),
                TextInput::make('abandoned_after_minutes')->label(__('Checkout counts as abandoned after (minutes)'))->numeric()->minValue(10),
                Toggle::make('double_opt_in')->label(__('Newsletter sign-ups confirm by e-mail (double opt-in)')),
                Text::make(fn () => __('Newsletter form: POST :url with email (and name).', ['url' => route('newsletter.subscribe')]))->columnSpanFull(),
            ]),
        ];
    }

    protected static function hours(): array
    {
        return collect(range(0, 23))->mapWithKeys(fn ($h) => [$h => sprintf('%02d:00', $h)])->all();
    }
}
