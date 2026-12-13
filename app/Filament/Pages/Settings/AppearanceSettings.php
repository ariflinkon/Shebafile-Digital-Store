<?php

namespace App\Filament\Pages\Settings;

use App\Support\Fonts;
use App\Support\Settings;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/** Storefront fonts (Bangla + English), text size / boldness and text colours. */
class AppearanceSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-paint-brush';

    protected static ?string $slug = 'settings/appearance';

    protected static ?int $navigationSort = 3;

    public static function group(): string
    {
        return 'appearance';
    }

    public static function getNavigationLabel(): string
    {
        return __('Fonts & appearance');
    }

    public function getTitle(): string
    {
        return __('Fonts & appearance');
    }

    protected function fields(): array
    {
        $options = fn (array $list) => collect($list)->mapWithKeys(fn ($f) => [$f => $f])->put('custom', __('Upload my own font file'))->all();
        $upload = fn (string $key) => FileUpload::make('font_'.$key.'_file')->label(__('Font file (.woff2, .woff or .ttf)'))
            ->disk('uploads')->directory('fonts/custom')->maxSize(2048)
            ->acceptedFileTypes(['font/woff2', 'font/woff', 'font/ttf', 'application/font-woff', 'application/x-font-ttf', 'application/octet-stream'])
            ->visible(fn (Get $get) => $get('font_'.$key) === 'custom')->required(fn (Get $get) => $get('font_'.$key) === 'custom');

        return [
            Section::make(__('Product cards'))->schema([
                Toggle::make('show_sales_count')->label(__('Show purchase counts'))->default(true)
                    ->helperText(__('"Sold N times" on product cards, shop listings and product pages. A product can override this (Products → Media).')),
            ]),
            Section::make(__('Fonts'))->description(__('Google fonts are downloaded to your server once when you save, so pages stay fast.'))->columns(2)->schema([
                Select::make('font_en')->label(__('English font'))->options($options(Fonts::ENGLISH))->default(Fonts::DEFAULT_EN)->required()->live()->native(false),
                Select::make('font_bn')->label(__('Bangla font'))->options($options(Fonts::BANGLA))->default(Fonts::DEFAULT_BN)->required()->live()->native(false),
                $upload('en'),
                $upload('bn'),
            ]),
            Section::make(__('Text size and boldness'))->columns(2)->schema([
                TextInput::make('body_size')->label(__('Body text size (px)'))->numeric()->minValue(14)->maxValue(20)->step(0.5)->default(16)->required(),
                TextInput::make('heading_scale')->label(__('Heading size (%)'))->numeric()->minValue(80)->maxValue(130)->default(100)->suffix('%')->required(),
                Select::make('body_weight')->label(__('Body text weight'))->options([300 => __('Light'), 400 => __('Normal'), 500 => __('Medium')])->default(400)->required()->native(false),
                Select::make('heading_weight')->label(__('Heading weight'))->options([600 => __('Semi bold'), 700 => __('Bold'), 800 => __('Extra bold')])->default(700)->required()->native(false),
            ]),
            Section::make(__('Text colours'))->description(__('Leave a colour empty to use the built-in premium palette. Each colour has a light-mode and a dark-mode value.'))->columns(2)->schema([
                ColorPicker::make('color_ink')->label(__('Heading colour'))->regex('/^#[0-9a-fA-F]{6}$/')->placeholder(Fonts::COLORS['ink'][0])->helperText(__('Light mode. Default :c', ['c' => Fonts::COLORS['ink'][0]])),
                ColorPicker::make('color_ink_dark')->label(__('Heading colour (dark mode)'))->regex('/^#[0-9a-fA-F]{6}$/')->placeholder(Fonts::COLORS['ink'][1])->helperText(__('Dark mode. Default :c', ['c' => Fonts::COLORS['ink'][1]])),
                ColorPicker::make('color_tx')->label(__('Body text colour'))->regex('/^#[0-9a-fA-F]{6}$/')->placeholder(Fonts::COLORS['tx'][0])->helperText(__('Light mode. Default :c', ['c' => Fonts::COLORS['tx'][0]])),
                ColorPicker::make('color_tx_dark')->label(__('Body text colour (dark mode)'))->regex('/^#[0-9a-fA-F]{6}$/')->placeholder(Fonts::COLORS['tx'][1])->helperText(__('Dark mode. Default :c', ['c' => Fonts::COLORS['tx'][1]])),
                ColorPicker::make('color_mute')->label(__('Muted text colour'))->regex('/^#[0-9a-fA-F]{6}$/')->placeholder(Fonts::COLORS['mute'][0])->helperText(__('Light mode. Default :c', ['c' => Fonts::COLORS['mute'][0]])),
                ColorPicker::make('color_mute_dark')->label(__('Muted text colour (dark mode)'))->regex('/^#[0-9a-fA-F]{6}$/')->placeholder(Fonts::COLORS['mute'][1])->helperText(__('Dark mode. Default :c', ['c' => Fonts::COLORS['mute'][1]])),
                ColorPicker::make('color_link')->label(__('Accent / link colour'))->regex('/^#[0-9a-fA-F]{6}$/')->placeholder(Fonts::COLORS['link'][0])->helperText(__('Light mode. Default :c', ['c' => Fonts::COLORS['link'][0]])),
                ColorPicker::make('color_link_dark')->label(__('Accent / link colour (dark mode)'))->regex('/^#[0-9a-fA-F]{6}$/')->placeholder(Fonts::COLORS['link'][1])->helperText(__('Dark mode. Default :c', ['c' => Fonts::COLORS['link'][1]])),
            ]),
        ];
    }

    protected function mutateBeforeFill(array $values): array
    {
        // The purchase-count switch is a store-wide setting (store.show_sales_count), shown here with the look of the cards.
        $values['show_sales_count'] = (bool) setting('store.show_sales_count', true);

        return $values + ['font_en' => Fonts::DEFAULT_EN, 'font_bn' => Fonts::DEFAULT_BN, 'body_size' => 16, 'heading_scale' => 100, 'body_weight' => 400, 'heading_weight' => 700];
    }

    protected function mutateBeforeSave(array $data): array
    {
        app(Settings::class)->set('store.show_sales_count', (bool) ($data['show_sales_count'] ?? true));
        unset($data['show_sales_count']);

        foreach (['en', 'bn'] as $key) {
            $family = $data['font_'.$key];
            $data['font_'.$key.'_css'] = $family === 'custom' ? null : Fonts::install($family);
            if ($family !== 'custom' && ! in_array($family, Fonts::BUNDLED, true) && ! $data['font_'.$key.'_css']) {
                Notification::make()->title(__('Could not download :font. Try again in a minute.', ['font' => $family]))->danger()->send();
                $data['font_'.$key] = $key === 'en' ? Fonts::DEFAULT_EN : Fonts::DEFAULT_BN;
            }
        }

        return $data;
    }
}
