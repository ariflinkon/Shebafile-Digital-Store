<?php

namespace App\Filament\Pages\Reports;

use App\Services\Reports\SalesReport;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Revenue, orders, best sellers, traffic sources and payment methods for a date range; CSV export. */
class SalesReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static string|UnitEnum|null $navigationGroup = 'sales';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'reports/sales';

    protected string $view = 'filament.pages.sales-report';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('reports.view');
    }

    public static function getNavigationLabel(): string
    {
        return __('Sales report');
    }

    public function getTitle(): string
    {
        return __('Sales report');
    }

    public function mount(): void
    {
        $this->from = today()->subDays(29)->toDateString();
        $this->to = today()->toDateString();
    }

    public function preset(string $preset): void
    {
        [$from, $to] = match ($preset) {
            'today' => [today(), today()],
            '7' => [today()->subDays(6), today()],
            'month' => [today()->startOfMonth(), today()],
            'last_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'year' => [today()->startOfYear(), today()],
            default => [today()->subDays(29), today()],
        };
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    public function report(): SalesReport
    {
        $from = rescue(fn () => Carbon::parse($this->from), today()->subDays(29), false);
        $to = rescue(fn () => Carbon::parse($this->to), today(), false);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        // At most two years in one view.
        if ($from->diffInDays($to) > 731) {
            $from = $to->copy()->subDays(731);
        }

        return SalesReport::between($from, $to);
    }

    protected function getViewData(): array
    {
        $report = $this->report();

        return [
            'summary' => $report->summary(),
            'daily' => array_reverse($report->daily(), true),
            'products' => $report->products(20),
            'sources' => $report->sources(),
            'methods' => $report->paymentMethods(),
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
        $report = $this->report();
        activity('reports')->causedBy(auth('admin')->user())->withProperties(['from' => $report->from->toDateString(), 'to' => $report->to->toDateString()])->log('sales report exported');

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['date', 'orders', 'revenue_bdt']);
            foreach ($report->daily() as $day => $row) {
                fputcsv($out, [$day, $row['orders'], $row['revenue']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['product', 'quantity', 'revenue_bdt']);
            foreach ($report->products(1000) as $row) {
                fputcsv($out, [$row['name'], $row['quantity'], $row['revenue']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['source', 'orders', 'revenue_bdt']);
            foreach ($report->sources() as $row) {
                fputcsv($out, [$row['source'], $row['orders'], $row['revenue']]);
            }
            fclose($out);
        }, 'sales-'.$report->from->format('Ymd').'-'.$report->to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
