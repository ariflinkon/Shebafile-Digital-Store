<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Actions\ExportCsvAction;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportCsvAction::make('orders', 'orders.export', [
                'number' => fn (Order $o) => $o->number,
                'status' => fn (Order $o) => $o->status,
                'created_at' => fn (Order $o) => $o->created_at,
                'paid_at' => fn (Order $o) => $o->paid_at,
                'customer_name' => fn (Order $o) => $o->customer_name,
                'customer_email' => fn (Order $o) => $o->customer_email,
                'customer_phone' => fn (Order $o) => $o->customer_phone,
                'items' => fn (Order $o) => $o->items->map(fn ($i) => $i->name.' x'.$i->quantity)->implode('; '),
                'subtotal_bdt' => fn (Order $o) => $o->subtotal,
                'discount_bdt' => fn (Order $o) => $o->discount_total,
                'total_bdt' => fn (Order $o) => $o->total,
                'refunded_bdt' => fn (Order $o) => $o->refunded_total,
                'coupons' => fn (Order $o) => (array) $o->coupon_codes,
                'payment_method' => fn (Order $o) => $o->payment_method_title ?: $o->payment_method,
                'transaction_id' => fn (Order $o) => $o->transaction_id,
                'source' => fn (Order $o) => ((array) $o->attribution)['utm_source'] ?? null,
                'created_via' => fn (Order $o) => $o->created_via,
            ], ['items']),
        ];
    }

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
