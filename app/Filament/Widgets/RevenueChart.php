<?php

namespace App\Filament\Widgets;

use App\Services\Reports\SalesReport;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class RevenueChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    // Filament polls widgets every 5 s by default: a revenue query every 5 s slows shared hosting.
    protected ?string $pollingInterval = null;

    public ?string $filter = '30';

    public static function canView(): bool
    {
        return (bool) auth('admin')->user()?->can('reports.view');
    }

    public function getHeading(): ?string
    {
        return __('Revenue (৳)');
    }

    protected function getFilters(): ?array
    {
        return ['7' => __('7 days'), '30' => __('30 days'), '90' => __('90 days')];
    }

    protected function getData(): array
    {
        $days = (int) ($this->filter ?: 30);
        $daily = SalesReport::between(today()->subDays($days - 1), today())->daily();

        return [
            'datasets' => [
                ['label' => __('Revenue'), 'data' => array_column($daily, 'revenue'), 'borderColor' => '#771095',
                    'backgroundColor' => 'rgba(119, 16, 149, 0.08)', 'fill' => true, 'tension' => 0.3],
                ['label' => __('Orders'), 'data' => array_column($daily, 'orders'), 'borderColor' => '#402B99', 'yAxisID' => 'orders',
                    'type' => 'bar', 'backgroundColor' => 'rgba(64, 43, 153, 0.25)'],
            ],
            'labels' => array_map(fn ($d) => Carbon::parse($d)->format('d M'), array_keys($daily)),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => ['beginAtZero' => true],
                'orders' => ['beginAtZero' => true, 'position' => 'right', 'grid' => ['drawOnChartArea' => false], 'ticks' => ['precision' => 0]],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
