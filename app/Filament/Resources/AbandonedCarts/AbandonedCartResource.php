<?php

namespace App\Filament\Resources\AbandonedCarts;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\PlacedInNavigation;
use App\Models\AbandonedCart;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Checkouts where the customer typed their contact details but did not order. */
class AbandonedCartResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'marketing';

    protected static ?string $model = AbandonedCart::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('admin.marketing.abandoned.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.marketing.abandoned.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('recoveredOrder:id,number'))
            ->columns([
                TextColumn::make('updated_at')->label(__('admin.orders.date'))->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('email')->label(__('admin.common.email'))->searchable()
                    ->description(fn (AbandonedCart $record) => trim($record->name.' '.$record->phone)),
                TextColumn::make('lines')->label(__('Products'))->wrap()
                    ->state(fn (AbandonedCart $record) => Product::query()->whereIn('id', array_column($record->lines, 'product_id'))->get(['id', 'name'])
                        ->map(fn ($p) => t($p->name))->join(', ')),
                TextColumn::make('value')->label(__('Value'))->formatStateUsing(fn ($state) => money($state, 'BDT', false))->sortable(),
                IconColumn::make('marketing_consent')->label(__('Consent'))->boolean(),
                TextColumn::make('recoveredOrder.number')->label(__('Recovered'))->placeholder('—')
                    ->url(fn (AbandonedCart $record) => $record->recovered_order_id ? OrderResource::getUrl('view', ['record' => $record->recovered_order_id]) : null),
            ])
            ->filters([
                TernaryFilter::make('recovered_at')->label(__('Recovered'))->nullable(),
            ])
            ->recordActions([
                Action::make('link')->label(__('Cart link'))->icon('heroicon-o-link')->color('gray')
                    ->visible(fn (AbandonedCart $record) => ! $record->recovered_at)
                    ->url(fn (AbandonedCart $record) => $record->recoverUrl(), shouldOpenInNewTab: true),
                DeleteAction::make(),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAbandonedCarts::route('/')];
    }
}
