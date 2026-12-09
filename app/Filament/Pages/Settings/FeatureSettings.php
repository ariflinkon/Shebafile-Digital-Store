<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/** Turn optional modules on or off. Every product is a one-time purchase; there are no subscriptions. */
class FeatureSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-puzzle-piece';

    protected static ?string $slug = 'settings/features';

    protected static ?int $navigationSort = 6;

    public static function group(): string
    {
        return 'features';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.features');
    }

    public function getTitle(): string
    {
        return __('admin.settings.features');
    }

    protected function fields(): array
    {
        return [
            Section::make()->columns(2)->schema([
                Toggle::make('membership')->label(__('Membership'))
                    ->helperText(__('One-time-priced access pass to selected products. Off by default.')),
                Toggle::make('multi_currency')->label(__('Multi-currency display (USD for visitors outside Bangladesh)')),
                Toggle::make('affiliates')->label(__('Affiliate / referral program')),
                Toggle::make('gift_cards')->label(__('Gift cards & vouchers')),
                Toggle::make('wishlist')->label(__('Wishlist')),
                Toggle::make('reviews')->label(__('Reviews & ratings')),
                Toggle::make('product_qa')->label(__('Product Q&A')),
                Toggle::make('blog')->label(__('Blog')),
                Toggle::make('knowledge_base')->label(__('Help center / knowledge base')),
                Toggle::make('social_proof')->label(__('“Someone just bought” notifications')),
            ]),
        ];
    }
}
