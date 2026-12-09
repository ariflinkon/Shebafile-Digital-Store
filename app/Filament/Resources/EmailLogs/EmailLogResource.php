<?php

namespace App\Filament\Resources\EmailLogs;

use App\Filament\Support\PlacedInNavigation;
use App\Models\EmailLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Every e-mail the site sent in the last 90 days, and the ones that failed. */
class EmailLogResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = EmailLog::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $slug = 'email-log';

    public static function getNavigationLabel(): string
    {
        return __('Sent e-mail log');
    }

    public static function getModelLabel(): string
    {
        return __('e-mail');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Sent e-mail log');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('settings.manage');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime('j M Y, g:i a')->sortable(),
                TextColumn::make('to')->label(__('To'))->searchable()->copyable(),
                TextColumn::make('subject')->label(__('Subject'))->searchable()->limit(60)->placeholder('—'),
                TextColumn::make('type')->label(__('Kind'))->badge()->color('gray'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn (string $state) => $state === 'sent' ? 'success' : 'danger'),
                TextColumn::make('error')->label(__('Error'))->limit(80)->tooltip(fn ($record) => $record->error)->toggleable(),
                TextColumn::make('mailer')->label(__('Sent with'))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(['sent' => __('Sent'), 'failed' => __('Failed')]),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListEmailLogs::route('/')];
    }
}
