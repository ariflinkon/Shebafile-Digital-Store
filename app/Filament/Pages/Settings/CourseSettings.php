<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

class CourseSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?string $slug = 'settings/courses';

    protected static ?int $navigationSort = 10;

    public static function group(): string
    {
        return 'courses';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.courses');
    }

    public function getTitle(): string
    {
        return __('admin.settings.courses');
    }

    protected function fields(): array
    {
        return [
            Section::make()->columns(2)->schema([
                Toggle::make('watermark')->label(__("Show the student's e-mail over videos"))->columnSpanFull(),
                Toggle::make('certificates')->label(__('Issue a certificate when a student finishes a course'))->columnSpanFull(),
                TextInput::make('video_link_hours')->label(__('Video links work for (hours)'))->numeric()->minValue(1)->maxValue(48)->required(),
            ]),
            Section::make('Bunny Stream')->description(__('Optional. For the safest video hosting: private videos that only play on this site through expiring links.'))
                ->columns(2)->schema([
                    TextInput::make('bunny_library_id')->label(__('Video library ID'))->maxLength(20),
                    TextInput::make('bunny_token_key')->label(__('Token authentication key'))->password()->revealable()
                        ->helperText(static::secretHint('bunny_token_key')),
                ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        $data['video_link_hours'] = (int) $data['video_link_hours'];

        return $data;
    }
}
