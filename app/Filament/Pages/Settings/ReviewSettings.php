<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/** Who may review, whether reviews need approval, whether questions show at once. */
class ReviewSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $slug = 'settings/reviews';

    protected static ?int $navigationSort = 14;

    public static function group(): string
    {
        return 'reviews';
    }

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('reviews.moderate') && (bool) auth('admin')->user()?->can('settings.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.reviews');
    }

    public function getTitle(): string
    {
        return __('admin.settings.reviews');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Reviews'))->columns(2)->schema([
                Toggle::make('buyers_only')->label(__('Only customers who bought the product can review it'))->columnSpanFull(),
                Toggle::make('auto_approve')->label(__('Publish good reviews from buyers without waiting for approval'))->live()->columnSpanFull(),
                Select::make('auto_approve_min_rating')->label(__('Publish at once when the rating is at least'))->native(false)
                    ->options([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★'])
                    ->visible(fn (Get $get) => (bool) $get('auto_approve')),
            ]),
            Section::make(__('Product questions'))->schema([
                Toggle::make('questions_auto_publish')->label(__('Show new questions before they are answered')),
            ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        $data['auto_approve_min_rating'] = (int) ($data['auto_approve_min_rating'] ?? 4);

        return $data;
    }
}
