<?php

namespace App\Filament\Widgets;

use App\Services\Reports\SalesReport;
use Filament\Widgets\Widget;

/** Best sellers of the last 30 days. */
class TopProducts extends Widget
{
    protected static ?int $sort = 4;

    protected string $view = 'filament.widgets.top-products';

    public static function canView(): bool
    {
        return (bool) auth('admin')->user()?->can('reports.view');
    }

    protected function getViewData(): array
    {
        return ['products' => SalesReport::between(today()->subDays(29), today())->products(6)];
    }
}
