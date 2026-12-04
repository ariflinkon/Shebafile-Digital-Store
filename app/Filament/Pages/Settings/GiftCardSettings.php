<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;

class GiftCardSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    protected static ?string $slug = 'settings/gift-cards';

    protected static ?int $navigationSort = 17;

    public static function group(): string
    {
        return 'gift_cards';
    }

    public static function canAccess(): bool
    {
        return feature('gift_cards') && (bool) auth('admin')->user()?->can('gift_cards.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.gift_cards');
    }

    public function getTitle(): string
    {
        return __('admin.settings.gift_cards');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Gift cards'))->schema([
                TextInput::make('valid_days')->label(__('New gift cards are valid for (days)'))->numeric()->minValue(0)->maxValue(3650)
                    ->helperText(__('0 = never expire.')),
                Text::make(__('To sell gift cards, create a product with the type "Gift card". Its price is the card value; buyers get the code by e-mail.')),
            ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        $data['valid_days'] = (int) ($data['valid_days'] ?? 365);

        return $data;
    }
}
