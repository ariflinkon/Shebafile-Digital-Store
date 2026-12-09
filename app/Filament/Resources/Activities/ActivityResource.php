<?php

namespace App\Filament\Resources\Activities;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/** Read-only audit trail: sign-ins, failed logins, and changes to users, settings, roles and more. */
class ActivityResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'activity';

    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'system';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('admin.activity.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.activity.plural');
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
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('log_name')->label(__('admin.activity.log'))->badge(),
                TextEntry::make('description')->label(__('admin.activity.event')),
                TextEntry::make('created_at')->label(__('admin.activity.when'))->dateTime(),
                TextEntry::make('causer.name')->label(__('admin.activity.causer'))->placeholder('-'),
                TextEntry::make('subject_type')->label(__('admin.activity.subject'))
                    ->formatStateUsing(fn ($state, Activity $record) => class_basename((string) $state).' #'.$record->subject_id),
            ]),
            Section::make(__('admin.activity.changes'))->schema([
                KeyValueEntry::make('properties')->hiddenLabel()
                    ->getStateUsing(fn (Activity $record) => collect($record->properties->toArray())
                        ->map(fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE))
                        ->all()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['causer', 'subject']))
            ->columns([
                TextColumn::make('created_at')->label(__('admin.activity.when'))->dateTime()->sortable(),
                TextColumn::make('log_name')->label(__('admin.activity.log'))->badge(),
                TextColumn::make('description')->label(__('admin.activity.event'))->searchable(),
                TextColumn::make('subject_type')->label(__('admin.activity.subject'))
                    ->formatStateUsing(fn ($state, Activity $record) => class_basename((string) $state).' #'.$record->subject_id),
                TextColumn::make('causer.name')->label(__('admin.activity.causer'))->placeholder('-')->searchable(),
                TextColumn::make('properties.ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('log_name')->label(__('admin.activity.log'))
                    ->options(fn () => Activity::query()->distinct()->pluck('log_name', 'log_name')->filter()->all()),
                SelectFilter::make('description')->label(__('admin.activity.event'))
                    ->options(fn () => Activity::query()->distinct()->pluck('description', 'description')->all()),
                Filter::make('created_at')->schema([
                    DatePicker::make('from'), DatePicker::make('until'),
                ])->query(fn (Builder $q, array $data) => $q
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivities::route('/'),
        ];
    }
}
