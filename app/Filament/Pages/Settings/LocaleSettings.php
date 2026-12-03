<?php

namespace App\Filament\Pages\Settings;

use App\Support\CurrencyManager;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * Which language and currency each visitor sees first.
 * Default rules: Bangladesh → বাংলা + ৳ BDT; every other country → English + $ USD.
 */
class LocaleSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static ?string $slug = 'settings/language';

    protected static ?int $navigationSort = 2;

    public static function group(): string
    {
        return 'locale';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.locale');
    }

    public function getTitle(): string
    {
        return __('admin.settings.locale');
    }

    protected function fields(): array
    {
        $locales = collect(config('shebafile.locales'))->map(fn ($l) => $l['native'])->all();
        $currencies = collect(app(CurrencyManager::class)->all())->mapWithKeys(fn ($c, $code) => [$code => "{$code} ({$c['symbol']})"])->all();

        return [
            Section::make(__('Visitor detection'))
                ->description(__('Visitors can always switch language and currency; their choice is remembered and wins over detection.'))
                ->columns(2)->schema([
                    Toggle::make('geo_detect')->label(__('Choose language & currency from the visitor’s country'))->columnSpanFull(),
                    Select::make('default')->label(__('Language when the country is unknown'))->options($locales)->required()->native(false),
                    Select::make('international_locale')->label(__('Language outside the countries below'))->options($locales)->required()->native(false),
                    Select::make('international_currency')->label(__('Currency outside the countries below'))->options($currencies)->required()->native(false),
                    Repeater::make('country_rules_list')->label(__('Country rules'))->columnSpanFull()->columns(3)
                        ->schema([
                            TextInput::make('country')->label(__('Country code (ISO)'))->required()->length(2)
                                ->dehydrateStateUsing(fn ($state) => strtoupper((string) $state)),
                            Select::make('locale')->label(__('Language'))->options($locales)->required()->native(false),
                            Select::make('currency')->label(__('Currency'))->options($currencies)->required()->native(false),
                        ])
                        ->defaultItems(0)
                        ->helperText(__('Default: BD → বাংলা + BDT.')),
                ]),
            Section::make(__('IP lookup'))->columns(2)->collapsed()->schema([
                TextInput::make('geo_provider')->label(__('Lookup URL'))->columnSpanFull()
                    ->helperText(__('Used only when Cloudflare does not send the country header. {ip} and {key} are replaced. Results are cached for 30 days per IP.')),
                TextInput::make('geo_api_key')->label(__('API key (optional)'))->password()->revealable()
                    ->helperText(static::secretHint('geo_api_key')),
            ]),
            Section::make(__('Display'))->columns(2)->schema([
                Toggle::make('bangla_digits')->label(__('Bangla digits on the Bangla site (১২৩)')),
                Select::make('admin_locale')->label(__('Default admin panel language'))->options($locales)->native(false),
            ]),
        ];
    }

    protected function mutateBeforeFill(array $values): array
    {
        // The settings store a map (BD => [...]); the form edits a list.
        $values['country_rules_list'] = collect((array) ($values['country_rules'] ?? []))
            ->map(fn ($r, $country) => ['country' => $country, 'locale' => $r['locale'] ?? null, 'currency' => $r['currency'] ?? null])
            ->values()->all();
        unset($values['country_rules']);

        return $values;
    }

    protected function mutateBeforeSave(array $data): array
    {
        $data['country_rules'] = collect($data['country_rules_list'] ?? [])
            ->filter(fn ($r) => filled($r['country'] ?? null))
            ->mapWithKeys(fn ($r) => [strtoupper($r['country']) => ['locale' => $r['locale'], 'currency' => $r['currency']]])
            ->all();
        unset($data['country_rules_list']);

        return $data;
    }
}
