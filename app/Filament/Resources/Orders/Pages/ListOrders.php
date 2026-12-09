<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    public function getTabs(): array
    {
        $counts = Order::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $tabs = ['all' => Tab::make(__('admin.common.all'))->badge($counts->sum())];
        foreach (Order::STATUSES as $status) {
            if ($counts->get($status)) {
                $tabs[$status] = Tab::make(__("admin.orders.status.{$status}"))
                    ->badge($counts->get($status))
                    ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));
            }
        }

        return $tabs;
    }
}
