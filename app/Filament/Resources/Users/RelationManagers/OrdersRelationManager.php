<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A customer's orders on their user page. */
class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.orders.plural');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth('admin')->user()?->can('orders.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('items:id,order_id,name,quantity'))
            ->columns([
                TextColumn::make('number')->label('#')->weight('bold'),
                TextColumn::make('created_at')->label(__('admin.orders.date'))->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('items')->label(__('admin.orders.items'))->wrap()
                    ->getStateUsing(fn (Order $record) => $record->items->pluck('name')->join(', ')),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("admin.orders.status.{$state}"))
                    ->color(fn (string $state) => Order::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('total')->label(__('admin.orders.total'))->alignEnd()
                    ->formatStateUsing(fn ($state) => OrderResource::bdt($state)),
            ])
            ->recordActions([
                ViewAction::make()->url(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record])),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
