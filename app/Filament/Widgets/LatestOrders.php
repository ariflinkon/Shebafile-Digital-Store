<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestOrders extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = ['lg' => 2];

    public static function canView(): bool
    {
        return (bool) auth('admin')->user()?->can('orders.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Latest orders'))
            ->query(Order::query()->latest('id')->limit(8))
            ->paginated(false)
            ->columns([
                TextColumn::make('number')->label('#')->weight('bold'),
                TextColumn::make('customer_name')->label(__('admin.common.name'))->description(fn (Order $record) => $record->customer_email),
                TextColumn::make('total')->formatStateUsing(fn ($state) => money($state, 'BDT', false)),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => __('admin.orders.status.'.$state))
                    ->color(fn ($state) => match ($state) {
                        'completed', 'processing' => 'success', 'pending' => 'warning', 'failed', 'cancelled', 'refunded' => 'danger', default => 'gray',
                    }),
                TextColumn::make('created_at')->since(),
            ])
            ->recordUrl(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record]));
    }
}
