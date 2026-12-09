<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

class AffiliateSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $slug = 'settings/affiliates';

    protected static ?int $navigationSort = 16;

    public static function group(): string
    {
        return 'affiliates';
    }

    public static function canAccess(): bool
    {
        return feature('affiliates') && (bool) auth('admin')->user()?->can('affiliates.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.affiliates');
    }

    public function getTitle(): string
    {
        return __('admin.settings.affiliates');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Affiliate program'))->columns(2)->schema([
                TextInput::make('commission_rate')->label(__('Default commission'))->numeric()->minValue(0)->maxValue(90)->suffix('%')->required(),
                TextInput::make('cookie_days')->label(__('A link counts for (days)'))->numeric()->minValue(1)->maxValue(365)->required(),
                TextInput::make('hold_days')->label(__('Wait before paying (refund window, days)'))->numeric()->minValue(0)->maxValue(90)->required(),
                TextInput::make('min_payout')->label(__('Minimum payout'))->numeric()->minValue(0)->prefix('৳')->required(),
                TextInput::make('terms_url')->label(__('Affiliate terms page'))->maxLength(255)->placeholder('/affiliate-terms'),
                Toggle::make('auto_approve')->label(__('Approve new affiliates automatically'))->inline(false),
            ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        foreach (['cookie_days', 'hold_days'] as $key) {
            $data[$key] = (int) $data[$key];
        }
        $data['commission_rate'] = (float) $data['commission_rate'];
        $data['min_payout'] = (float) $data['min_payout'];

        return $data;
    }
}
