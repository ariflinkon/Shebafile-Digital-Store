<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

class CheckoutSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $slug = 'settings/checkout';

    protected static ?int $navigationSort = 8;

    public static function group(): string
    {
        return 'checkout';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.checkout');
    }

    public function getTitle(): string
    {
        return __('admin.settings.checkout');
    }

    protected function fields(): array
    {
        return [
            Section::make()->columns(2)->schema([
                Toggle::make('auto_complete_digital')->label(__('Mark paid orders Completed right away (digital delivery)'))->columnSpanFull(),
                Toggle::make('require_phone')->label(__('Mobile number required at checkout'))->columnSpanFull(),
                TextInput::make('pending_expiry_hours')->label(__('Cancel unpaid orders after (hours)'))->numeric()->minValue(1)->maxValue(720),
                TextInput::make('terms_page_url')->label(__('Terms page URL (adds an "I agree" checkbox)'))->url(),
            ]),
        ];
    }
}
