<?php

namespace App\Filament\Resources\NotFoundLogs;

use App\Filament\Support\PlacedInNavigation;
use App\Models\NotFoundLog;
use App\Models\Redirect;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Addresses visitors asked for that do not exist: fix them with a redirect. */
class NotFoundLogResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = NotFoundLog::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|UnitEnum|null $navigationGroup = 'content';

    protected static ?int $navigationSort = 21;

    public static function getModelLabel(): string
    {
        return __('admin.seo.not_found');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.seo.not_found_plural');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('seo.manage');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return static::canViewAny();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('path')->label(__('Address'))->searchable()->limit(70)->tooltip(fn (NotFoundLog $record) => $record->path)
                    ->description(fn (NotFoundLog $record) => $record->referer ? __('from :url', ['url' => str($record->referer)->limit(60)]) : null),
                TextColumn::make('hits')->label(__('Times'))->numeric()->sortable(),
                TextColumn::make('last_seen_at')->label(__('Last seen'))->since()->sortable(),
            ])
            ->recordActions([
                Action::make('redirect')->label(__('Redirect'))->icon('heroicon-o-arrow-uturn-right')
                    ->schema([TextInput::make('to_url')->label(__('New address'))->required()->maxLength(500)->placeholder('/product/new-name')
                        ->regex('~^(/|https?://)~i')])
                    ->action(function (NotFoundLog $record, array $data) {
                        Redirect::point($record->path, $data['to_url']);
                        $record->delete();
                        Notification::make()->title(__('Redirect saved.'))->success()->send();
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()])
            ->defaultSort('hits', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageNotFoundLogs::route('/')];
    }
}
