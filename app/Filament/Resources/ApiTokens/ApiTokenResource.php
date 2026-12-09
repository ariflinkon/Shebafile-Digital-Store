<?php

namespace App\Filament\Resources\ApiTokens;

use App\Filament\Support\PlacedInNavigation;
use App\Models\ApiToken;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** REST API keys for n8n, Zapier, Make and scripts. The full key is shown once, when created. */
class ApiTokenResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = ApiToken::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|UnitEnum|null $navigationGroup = 'system';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('API key');
    }

    public static function getPluralModelLabel(): string
    {
        return __('API keys');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('integrations.manage');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function abilityOptions(): array
    {
        return collect(ApiToken::ABILITIES)->mapWithKeys(fn ($a) => [$a => $a])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(100)->placeholder('n8n'),
            CheckboxList::make('abilities')->label(__('Permissions'))->options(static::abilityOptions())->columns(2)->required()
                ->default(['orders:read', 'products:read', 'customers:read'])->bulkToggleable(),
            DateTimePicker::make('expires_at')->label(__('Expires'))->native(false)->helperText(__('Empty = never.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->weight('medium')
                    ->description(fn (ApiToken $record) => $record->prefix.'…'),
                TextColumn::make('abilities')->label(__('Permissions'))->badge()->color('gray'),
                TextColumn::make('last_used_at')->label(__('Last used'))->since()->placeholder(__('Never'))->sortable()
                    ->description(fn (ApiToken $record) => $record->last_used_ip),
                TextColumn::make('expires_at')->label(__('Expires'))->date()->placeholder(__('Never')),
                TextColumn::make('revoked_at')->label(__('Status'))->badge()
                    ->state(fn (ApiToken $record) => $record->revoked_at ? __('Revoked') : ($record->expires_at?->isPast() ? __('Expired') : __('Active')))
                    ->color(fn (string $state) => $state === __('Active') ? 'success' : 'gray'),
            ])
            ->recordActions([
                Action::make('revoke')->label(__('Revoke'))->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()
                    ->modalDescription(__('Anything using this key stops working at once.'))
                    ->visible(fn (ApiToken $record) => ! $record->revoked_at)
                    ->action(fn (ApiToken $record) => $record->update(['revoked_at' => now()])),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageApiTokens::route('/')];
    }
}
