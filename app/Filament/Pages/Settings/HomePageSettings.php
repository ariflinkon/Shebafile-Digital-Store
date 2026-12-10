<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Support\BlockBuilder;
use BackedEnum;
use Filament\Schemas\Components\Section;

/** The home page as a list of sections: reorder, hide, edit texts, add page-builder sections or remove any. */
class HomePageSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $slug = 'home-page';

    public static function group(): string
    {
        return 'home';
    }

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('content.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('Home page');
    }

    public function getTitle(): string
    {
        return __('Home page');
    }

    /** The sections a store starts with (same as the original design). */
    public static function defaultSections(): array
    {
        return array_map(fn ($type) => ['type' => $type, 'data' => []], array_keys(BlockBuilder::HOME_SECTIONS));
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Sections'))
                ->description(__('Drag to reorder, switch "Hide this section" off/on, or add any page section (text, image, products, FAQ, video…).'))
                ->schema([BlockBuilder::make('sections', forHome: true)]),
        ];
    }

    protected function mutateBeforeFill(array $values): array
    {
        $values['sections'] = filled($values['sections'] ?? null) ? $values['sections'] : static::defaultSections();

        return $values;
    }
}
