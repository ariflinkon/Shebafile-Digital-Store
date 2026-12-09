<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasDateRange;
use App\Filament\Support\PlacedInNavigation;
use App\Services\Reports\StoreAnalytics;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Conversion funnel, product performance, new vs returning customers, best customers, coupons, devices and countries. */
class AnalyticsPage extends Page
{
    use HasDateRange;
    use PlacedInNavigation;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-pie';

    protected static string|UnitEnum|null $navigationGroup = 'sales';

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'reports/analytics';

    protected string $view = 'filament.pages.analytics';

    public string $sort = 'revenue';

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('reports.view');
    }

    public static function getNavigationLabel(): string
    {
        return __('Analytics');
    }

    public function getTitle(): string
    {
        return __('Store analytics');
    }

    public function analytics(): StoreAnalytics
    {
        return StoreAnalytics::between(...$this->range());
    }

    public function sortBy(string $column): void
    {
        $this->sort = in_array($column, ['revenue', 'views', 'carts', 'orders', 'conversion'], true) ? $column : 'revenue';
    }

    protected function getViewData(): array
    {
        $a = $this->analytics();

        return [
            'funnel' => $a->funnel(),
            'products' => $a->products(30, $this->sort),
            'notBought' => $a->viewedNotBought(),
            'customers' => $a->customers(),
            'topCustomers' => $a->topCustomers(15),
            'coupons' => $a->coupons(),
            'devices' => $a->devices(),
            'countries' => $a->countries(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label(__('Export CSV'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => (bool) auth('admin')->user()?->can('reports.export'))
                ->action(fn () => $this->export()),
        ];
    }

    public function export(): StreamedResponse
    {
        $a = $this->analytics();
        activity('reports')->causedBy(auth('admin')->user())->withProperties(['from' => $a->from->toDateString(), 'to' => $a->to->toDateString()])->log('analytics exported');

        return response()->streamDownload(function () use ($a) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['product', 'views', 'add_to_cart', 'orders', 'units', 'revenue_bdt', 'conversion_percent']);
            foreach ($a->products(5000) as $r) {
                fputcsv($out, [$r['name'], $r['views'], $r['carts'], $r['orders'], $r['units'], $r['revenue'], $r['conversion']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['customer_email', 'name', 'orders', 'revenue_bdt', 'last_paid_at']);
            foreach ($a->topCustomers(1000) as $r) {
                fputcsv($out, [$r['email'], $r['name'], $r['orders'], $r['revenue'], $r['last_paid_at']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['coupon', 'uses', 'discount_bdt', 'order_revenue_bdt']);
            foreach ($a->coupons() as $r) {
                fputcsv($out, [$r['code'], $r['uses'], $r['discount'], $r['revenue']]);
            }
            fclose($out);
        }, 'analytics-'.$a->from->format('Ymd').'-'.$a->to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
