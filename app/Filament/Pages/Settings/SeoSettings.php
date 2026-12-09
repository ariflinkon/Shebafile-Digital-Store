<?php

namespace App\Filament\Pages\Settings;

use App\Http\Controllers\SeoController;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Facades\Cache;

/** Default meta description, share image, search-console verification, robots.txt, 404 log. */
class SeoSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static ?string $slug = 'settings/seo';

    protected static ?int $navigationSort = 13;

    public static function group(): string
    {
        return 'seo';
    }

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('seo.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.seo');
    }

    public function getTitle(): string
    {
        return __('admin.settings.seo');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Search results & sharing'))->columns(2)->schema([
                Textarea::make('default_description.bn')->label(__('Default description').' (বাংলা)')->rows(3)->maxLength(170),
                Textarea::make('default_description.en')->label(__('Default description').' (English)')->rows(3)->maxLength(170),
                FileUpload::make('og_image')->label(__('Share image (1200 × 630)'))->image()->disk('uploads')->directory('seo'),
                TextInput::make('title_separator')->label(__('Title separator'))->maxLength(5),
            ]),
            Section::make(__('Search engines'))->columns(2)->schema([
                TextInput::make('google_verification')->label(__('Google Search Console verification code'))->maxLength(100),
                TextInput::make('bing_verification')->label(__('Bing Webmaster verification code'))->maxLength(100),
                Textarea::make('robots_extra')->label(__('Extra robots.txt lines'))->rows(3)->columnSpanFull(),
                Toggle::make('noindex_site')->label(__('Hide the whole site from search engines (staging copy only)')),
                Toggle::make('auto_redirect_slugs')->label(__('Redirect old addresses when a product or category URL changes')),
                Toggle::make('log_404')->label(__('Keep a list of pages not found')),
                Text::make(fn () => __('Sitemap: :sitemap · robots.txt: :robots', ['sitemap' => route('sitemap'), 'robots' => route('robots')]))->columnSpanFull(),
            ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        Cache::forget(SeoController::CACHE_KEY);

        return $data;
    }
}
