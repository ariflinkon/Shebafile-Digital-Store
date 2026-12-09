<?php

namespace App\Filament\Resources\Currencies;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Currency;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Display currencies and admin-set exchange rates (base: BDT). */
class CurrencyResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'settings';

    protected static ?string $model = Currency::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-currency-bangladeshi';

    protected static string|UnitEnum|null $navigationGroup = 'settings';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('admin.currencies.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.currencies.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('code')->label(__('admin.currencies.code'))->required()->length(3)
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?Currency $record) => (bool) $record?->is_base),
                TextInput::make('symbol')->label(__('admin.currencies.symbol'))->required()->maxLength(8),
                TextInput::make('name.bn')->label(__('admin.common.name').' (বাংলা)')->required(),
                TextInput::make('name.en')->label(__('admin.common.name').' (English)')->required(),
                TextInput::make('rate')->label(__('admin.currencies.rate'))->numeric()->required()
                    ->minValue(0.000001)->helperText(__('admin.currencies.rate_hint'))
                    ->disabled(fn (?Currency $record) => (bool) $record?->is_base),
                Select::make('symbol_position')->label(__('admin.currencies.symbol_position'))->native(false)->required()
                    ->options(['before' => __('admin.currencies.before'), 'after' => __('admin.currencies.after')])->default('before'),
                TextInput::make('decimals')->label(__('admin.currencies.decimals'))->numeric()->minValue(0)->maxValue(4)->default(2)->required(),
                TextInput::make('sort')->label(__('admin.currencies.sort'))->numeric()->default(0),
                Toggle::make('is_active')->label(__('admin.common.active'))->default(true)
                    ->disabled(fn (?Currency $record) => (bool) $record?->is_base),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('code')->label(__('admin.currencies.code'))->weight('bold')
                    ->description(fn (Currency $record) => t($record->name)),
                TextColumn::make('symbol')->label(__('admin.currencies.symbol')),
                TextColumn::make('rate')->label(__('admin.currencies.rate'))->numeric(4),
                IconColumn::make('is_base')->label(__('admin.currencies.is_base'))->boolean(),
                ToggleColumn::make('is_active')->label(__('admin.common.active'))
                    ->disabled(fn (Currency $record) => $record->is_base),
                TextColumn::make('updated_at')->label(__('admin.common.updated'))->since(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Currency $record) => $record->is_base),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan('manage') && ! $record->is_base;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCurrencies::route('/'),
            'create' => Pages\CreateCurrency::route('/create'),
            'edit' => Pages\EditCurrency::route('/{record}/edit'),
        ];
    }
}
