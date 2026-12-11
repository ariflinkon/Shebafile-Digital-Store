<?php

namespace App\Filament\Resources\WaitlistEntries;

use App\Filament\Support\PlacedInNavigation;
use App\Models\WaitlistEntry;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** People waiting for coming-soon / pre-order products. They get one e-mail when the product can be bought. */
class WaitlistEntryResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = WaitlistEntry::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static string|UnitEnum|null $navigationGroup = 'catalog';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'waitlist';

    public static function getModelLabel(): string
    {
        return __('waitlist entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Waitlist');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('products.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return (bool) auth('admin')->user()?->can('products.update');
    }

    public static function canDeleteAny(): bool
    {
        return (bool) auth('admin')->user()?->can('products.update');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('product:id,name,slug'))
            ->columns([
                TextColumn::make('product.name')->label(__('Product'))->getStateUsing(fn ($record, $column) => t(data_get($record, $column->getName())))->searchable(query: fn ($query, string $search) => $query
                    ->whereHas('product', fn ($query) => $query->where('name', 'like', "%$search%"))),
                TextColumn::make('email')->label(__('E-mail'))->searchable()->copyable(),
                TextColumn::make('name')->label(__('Name'))->placeholder('—'),
                TextColumn::make('created_at')->label(__('Joined'))->since()->sortable(),
                TextColumn::make('notified_at')->label(__('E-mailed'))->since()->placeholder(__('Waiting')),
            ])
            ->filters([
                SelectFilter::make('product_id')->label(__('Product'))->relationship('product', 'slug')->searchable()
                    ->getOptionLabelFromRecordUsing(fn ($record) => t($record->name)),
                TernaryFilter::make('notified_at')->label(__('E-mailed'))->nullable(),
            ])
            ->recordActions([DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWaitlistEntries::route('/')];
    }
}
