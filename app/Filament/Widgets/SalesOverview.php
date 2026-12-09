<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Services\Reports\SalesReport;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

/** Today, this month, orders, new customers, and what needs attention. Cached for 5 minutes. */
class SalesOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return (bool) auth('admin')->user()?->can('reports.view');
    }

    protected function getStats(): array
    {
        $d = Cache::remember('dashboard.sales', now()->addMinutes(5), function () {
            $today = SalesReport::between(today(), today())->summary();
            $yesterday = SalesReport::between(today()->subDay(), today()->subDay())->summary();
            $month = SalesReport::between(now()->startOfMonth(), now())->summary();
            $lastMonth = SalesReport::between(now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow())->summary();

            return [
                'today' => $today, 'yesterday' => $yesterday, 'month' => $month, 'last_month' => $lastMonth,
                'spark' => array_column(SalesReport::between(today()->subDays(13), today())->daily(), 'revenue'),
                'pending' => Order::query()->where('status', 'pending')->where('created_at', '>=', now()->subDay())->count(),
            ];
        });

        return [
            $this->money(__('Revenue today'), $d['today']['revenue'], $d['yesterday']['revenue'], __('vs yesterday'))->chart($d['spark']),
            $this->money(__('Revenue this month'), $d['month']['revenue'], $d['last_month']['revenue'], __('vs same days last month')),
            Stat::make(__('Orders this month'), number_format($d['month']['orders']))
                ->description(__('Average :amount', ['amount' => money($d['month']['average'], 'BDT', false)])),
            Stat::make(__('New customers this month'), number_format($d['month']['new_customers']))
                ->description(trans_choice(':count unpaid order in 24 hours|:count unpaid orders in 24 hours', $d['pending']))
                ->color($d['pending'] ? 'warning' : 'gray'),
        ];
    }

    protected function money(string $label, float $now, float $before, string $compare): Stat
    {
        $change = SalesReport::change($now, $before);
        $stat = Stat::make($label, money($now, 'BDT', false));

        return $change === null ? $stat : $stat
            ->description(($change >= 0 ? '+' : '').$change.'% '.$compare)
            ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($change >= 0 ? 'success' : 'danger');
    }
}
