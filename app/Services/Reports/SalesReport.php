<?php

namespace App\Services\Reports;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales figures for the dashboard and Reports page. Money is in BDT (every price is stored
 * in BDT); a sale counts on the day it was paid. Imported old-shop orders are included.
 */
class SalesReport
{
    public CarbonImmutable $from;

    public CarbonImmutable $to;

    public function __construct(CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null)
    {
        $this->from = CarbonImmutable::parse($from ?? now()->subDays(29))->startOfDay();
        $this->to = CarbonImmutable::parse($to ?? now())->endOfDay();
    }

    public static function between(CarbonInterface|string|null $from, CarbonInterface|string|null $to): self
    {
        return new self($from, $to);
    }

    protected function paid(): Builder
    {
        return Order::query()->paid()->whereBetween('paid_at', [$this->from, $this->to]);
    }

    /** @return array{revenue: float, orders: int, average: float, items: int, discounts: float, new_customers: int, refunded: float, refunds: int} */
    public function summary(): array
    {
        $row = $this->paid()->toBase()->selectRaw('count(*) as orders, coalesce(sum(total), 0) as revenue, coalesce(sum(discount_total), 0) as discounts')->first();
        $refunds = Order::query()->where('status', 'refunded')->whereBetween('updated_at', [$this->from, $this->to])
            ->toBase()->selectRaw('count(*) as c, coalesce(sum(total), 0) as s')->first();
        $orders = (int) $row->orders;

        return [
            'revenue' => round((float) $row->revenue, 2),
            'orders' => $orders,
            'average' => $orders ? round((float) $row->revenue / $orders, 2) : 0.0,
            'items' => (int) OrderItem::query()->whereIn('order_id', $this->paid()->select('id'))->sum('quantity'),
            'discounts' => round((float) $row->discounts, 2),
            'new_customers' => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'customer'))
                ->where('source', '!=', 'import')->whereBetween('created_at', [$this->from, $this->to])->count(),
            'refunded' => round((float) $refunds->s, 2),
            'refunds' => (int) $refunds->c,
        ];
    }

    /** @return array<string, array{revenue: float, orders: int}> every day in the range, Y-m-d => totals */
    public function daily(): array
    {
        $rows = $this->paid()->toBase()
            ->selectRaw('DATE(paid_at) as day, count(*) as orders, coalesce(sum(total), 0) as revenue')
            ->groupBy(DB::raw('DATE(paid_at)'))->get()->keyBy('day');

        $days = [];
        foreach (CarbonPeriod::create($this->from, $this->to->startOfDay()) as $day) {
            $key = $day->format('Y-m-d');
            $days[$key] = ['revenue' => round((float) ($rows[$key]->revenue ?? 0), 2), 'orders' => (int) ($rows[$key]->orders ?? 0)];
        }

        return $days;
    }

    /** @return list<array{product_id: ?int, name: string, quantity: int, revenue: float}> */
    public function products(int $limit = 20): array
    {
        return OrderItem::query()->whereIn('order_id', $this->paid()->select('id'))->toBase()
            ->selectRaw('product_id, max(name) as name, sum(quantity) as quantity, sum(total) as revenue')
            ->groupBy('product_id')->orderByDesc('revenue')->limit($limit)->get()
            ->map(fn ($r) => ['product_id' => $r->product_id ? (int) $r->product_id : null, 'name' => (string) $r->name,
                'quantity' => (int) $r->quantity, 'revenue' => round((float) $r->revenue, 2)])
            ->all();
    }

    /** Revenue by where the buyer came from (utm_source, else the referring site, else "direct"). */
    public function sources(): array
    {
        $totals = [];
        $this->paid()->select(['id', 'total', 'attribution'])->lazyById(500)->each(function (Order $order) use (&$totals) {
            $a = (array) $order->attribution;
            $source = $a['utm_source'] ?? match (true) {
                isset($a['fbclid']) => 'facebook',
                isset($a['gclid']) => 'google',
                isset($a['ttclid']) => 'tiktok',
                isset($a['referrer']) => preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', (string) parse_url((string) $a['referrer'], PHP_URL_HOST)),
                default => 'direct',
            };
            $key = mb_strtolower((string) $source) ?: 'direct';
            $totals[$key] ??= ['source' => $key, 'orders' => 0, 'revenue' => 0.0];
            $totals[$key]['orders']++;
            $totals[$key]['revenue'] += (float) $order->total;
        });
        usort($totals, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return array_values($totals);
    }

    /** Revenue by payment method (bKash, Nagad, card … as EPS reports it). */
    public function paymentMethods(): array
    {
        return $this->paid()->toBase()
            ->selectRaw("coalesce(nullif(payment_method_title, ''), payment_method, 'other') as method, count(*) as orders, sum(total) as revenue")
            ->groupBy('method')->orderByDesc('revenue')->get()
            ->map(fn ($r) => ['method' => (string) $r->method, 'orders' => (int) $r->orders, 'revenue' => round((float) $r->revenue, 2)])
            ->all();
    }

    /** Percentage change, or null when there is nothing to compare with. */
    public static function change(float $now, float $before): ?float
    {
        return $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    }
}
