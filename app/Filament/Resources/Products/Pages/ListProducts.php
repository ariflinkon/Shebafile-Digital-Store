<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function getTabs(): array
    {
        $counts = Product::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $tabs = ['all' => Tab::make(__('admin.common.all'))->badge($counts->sum())];
        foreach (Product::STATUSES as $status) {
            if ($counts->get($status)) {
                $tabs[$status] = Tab::make(__("admin.products.status.{$status}"))
                    ->badge($counts->get($status))
                    ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));
            }
        }

        return $tabs;
    }
}
