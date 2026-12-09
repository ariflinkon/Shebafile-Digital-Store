<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Cache;

/** "Someone just bought" toasts built from real paid orders (switched on in Settings → Features). */
class SocialProofSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $slug = 'settings/social-proof';

    protected static ?int $navigationSort = 7;

    public static function group(): string
    {
        return 'social_proof';
    }

    public static function getNavigationLabel(): string
    {
        return __('Social proof');
    }

    public function getTitle(): string
    {
        return __('Social proof');
    }

    protected function fields(): array
    {
        return [
            Section::make()->schema([
                Placeholder::make('status')->hiddenLabel()->content(fn () => feature('social_proof')
                    ? __('On. Toasts show real purchases only, never made-up ones.')
                    : __('Off. Switch it on in Settings → Features. Toasts show real purchases only, never made-up ones.')),
            ]),
            Section::make(__('What is shown'))->columns(2)->schema([
                TextInput::make('days')->label(__('Orders from the last (days)'))->numeric()->integer()->minValue(1)->maxValue(90)->required(),
                TextInput::make('limit')->label(__('Newest orders to rotate'))->numeric()->integer()->minValue(1)->maxValue(50)->required(),
                Radio::make('names')->label(__('Buyer name'))->options([
                    'first' => __('First name (Rahim)'), 'initial' => __('Initial (R.)'), 'none' => __('No name ("Someone")'),
                ])->required(),
                Toggle::make('show_place')->label(__('Show city / district'))->inline(false),
                TextInput::make('min_age_minutes')->label(__('Wait after payment (minutes)'))->numeric()->integer()->minValue(0)->maxValue(1440),
            ]),
            Section::make(__('Timing'))->columns(3)->schema([
                TextInput::make('first_delay')->label(__('First toast after (seconds)'))->numeric()->integer()->minValue(0)->maxValue(300),
                TextInput::make('interval')->label(__('Between toasts (seconds)'))->numeric()->integer()->minValue(5)->maxValue(600),
                TextInput::make('per_page_max')->label(__('Toasts per page view'))->numeric()->integer()->minValue(1)->maxValue(20),
                CheckboxList::make('hide_on')->label(__('Do not show on'))->columns(3)->columnSpanFull()->options([
                    'checkout' => __('Checkout'), 'cart' => __('Cart'), 'account' => __('Customer account'), 'blog' => __('Blog'), 'help' => __('Help center'),
                ]),
            ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        Cache::forget('social-proof.feed.bn');
        Cache::forget('social-proof.feed.en');

        return $data;
    }
}
