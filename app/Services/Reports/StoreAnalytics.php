<?php

namespace App\Services\Reports;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Product, customer and coupon analysis for a date range (Admin → Reports → Analytics).
 * Sales are paid orders by paid date, in BDT; views and add-to-carts come from product_daily_stats.
 */
class StoreAnalytics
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

    protected function stats(): \Illuminate\Database\Query\Builder
    {
        return DB::table('product_daily_stats')->whereBetween('date', [$this->from->toDateString(), $this->to->toDateString()]);
    }

    /** Views → add to cart → orders placed → paid orders. */
    public function funnel(): array
    {
        $s = $this->stats()->selectRaw('coalesce(sum(views), 0) as views, coalesce(sum(carts), 0) as carts')->first();
        $placed = Order::query()->where('created_via', 'checkout')->whereBetween('created_at', [$this->from, $this->to])->count();
        $paid = (clone $this->paid())->where('created_via', 'checkout')->count();
        $views = (int) $s->views;

        return [
            'views' => $views,
            'carts' => (int) $s->carts,
            'placed' => $placed,
            'paid' => $paid,
            'cart_rate' => static::rate((int) $s->carts, $views),
            'conversion' => static::rate($paid, $views),
            'payment_rate' => static::rate($paid, $placed),
        ];
    }

    /**
     * Each product with views, add-to-carts, orders, units, revenue and conversion (orders ÷ views).
     *
     * @return list<array{product_id: int, name: string, views: int, carts: int, orders: int, units: int, revenue: float, conversion: ?float}>
     */
    public function products(int $limit = 50, string $sort = 'revenue'): array
    {
        $sales = OrderItem::query()->whereIn('order_id', $this->paid()->select('id'))->whereNotNull('product_id')->toBase()
            ->selectRaw('product_id, count(distinct order_id) as orders, sum(quantity) as units, sum(total) as revenue')
            ->groupBy('product_id')->get()->keyBy('product_id');
        $stats = $this->stats()->selectRaw('product_id, sum(views) as views, sum(carts) as carts')->groupBy('product_id')->get()->keyBy('product_id');

        $rows = [];
        foreach ($sales->keys()->merge($stats->keys())->unique() as $id) {
            $views = (int) ($stats[$id]->views ?? 0);
            $orders = (int) ($sales[$id]->orders ?? 0);
            $rows[] = [
                'product_id' => (int) $id,
                'views' => $views,
                'carts' => (int) ($stats[$id]->carts ?? 0),
                'orders' => $orders,
                'units' => (int) ($sales[$id]->units ?? 0),
                'revenue' => round((float) ($sales[$id]->revenue ?? 0), 2),
                'conversion' => static::rate($orders, $views),
            ];
        }
        $key = in_array($sort, ['revenue', 'views', 'carts', 'orders', 'conversion'], true) ? $sort : 'revenue';
        usort($rows, fn ($a, $b) => [$b[$key] ?? -1, $b['revenue'], $b['views']] <=> [$a[$key] ?? -1, $a['revenue'], $a['views']]);
        $rows = array_slice($rows, 0, $limit);

        $names = Product::query()->withTrashed()->whereKey(array_column($rows, 'product_id'))->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)]);

        return array_map(fn ($r) => ['name' => $names[$r['product_id']] ?? '#'.$r['product_id']] + $r, $rows);
    }

    /** Products people look at but do not buy (most views, no paid order in the range). */
    public function viewedNotBought(int $limit = 10): array
    {
        return array_values(array_slice(array_filter($this->products(500, 'views'), fn ($r) => $r['views'] > 0 && $r['orders'] === 0), 0, $limit));
    }

    /**
     * New buyers (first paid order in this range) against returning buyers, plus the share of all buyers who bought twice or more.
     *
     * @return array{new: int, new_revenue: float, returning: int, returning_revenue: float, repeat_rate: ?float, lifetime_value: float}
     */
    public function customers(): array
    {
        $email = 'lower(customer_email)';
        $inRange = $this->paid()->whereNotNull('customer_email')->toBase()
            ->selectRaw("$email as email, sum(total) as revenue")->groupBy(DB::raw($email))->get();
        $before = Order::query()->paid()->where('paid_at', '<', $this->from)->whereNotNull('customer_email')
            ->whereIn(DB::raw($email), $inRange->pluck('email'))->toBase()->selectRaw("$email as email")->distinct()->pluck('email')->flip();

        $out = ['new' => 0, 'new_revenue' => 0.0, 'returning' => 0, 'returning_revenue' => 0.0];
        foreach ($inRange as $row) {
            $kind = isset($before[$row->email]) ? 'returning' : 'new';
            $out[$kind]++;
            $out[$kind.'_revenue'] += (float) $row->revenue;
        }

        $all = Order::query()->paid()->whereNotNull('customer_email')->toBase()
            ->selectRaw("$email as email, count(*) as orders, sum(total) as revenue")->groupBy(DB::raw($email));
        $totals = DB::query()->fromSub($all, 'c')->selectRaw('count(*) as buyers, sum(case when orders > 1 then 1 else 0 end) as repeaters, coalesce(avg(revenue), 0) as ltv')->first();

        return [
            'new' => $out['new'],
            'new_revenue' => round($out['new_revenue'], 2),
            'returning' => $out['returning'],
            'returning_revenue' => round($out['returning_revenue'], 2),
            'repeat_rate' => static::rate((int) $totals->repeaters, (int) $totals->buyers),
            'lifetime_value' => round((float) $totals->ltv, 2),
        ];
    }

    /** @return list<array{email: string, name: string, user_id: ?int, orders: int, revenue: float, last_paid_at: string}> */
    public function topCustomers(int $limit = 20): array
    {
        return $this->paid()->whereNotNull('customer_email')->toBase()
            ->selectRaw('lower(customer_email) as email, max(customer_name) as name, max(user_id) as user_id, count(*) as orders, sum(total) as revenue, max(paid_at) as last_paid_at')
            ->groupBy(DB::raw('lower(customer_email)'))->orderByDesc('revenue')->limit($limit)->get()
            ->map(fn ($r) => ['email' => (string) $r->email, 'name' => (string) $r->name, 'user_id' => $r->user_id ? (int) $r->user_id : null,
                'orders' => (int) $r->orders, 'revenue' => round((float) $r->revenue, 2), 'last_paid_at' => (string) $r->last_paid_at])
            ->all();
    }

    /** @return list<array{code: string, uses: int, discount: float, revenue: float}> coupons used on paid orders in the range */
    public function coupons(): array
    {
        return DB::table('coupon_usages')
            ->join('coupons', 'coupons.id', '=', 'coupon_usages.coupon_id')
            ->joinSub($this->paid()->select(['id', 'total']), 'o', 'o.id', '=', 'coupon_usages.order_id')
            ->selectRaw('coupons.code as code, count(*) as uses, sum(coupon_usages.discount) as discount, sum(o.total) as revenue')
            ->groupBy('coupons.code')->orderByDesc('uses')->get()
            ->map(fn ($r) => ['code' => (string) $r->code, 'uses' => (int) $r->uses, 'discount' => round((float) $r->discount, 2), 'revenue' => round((float) $r->revenue, 2)])
            ->all();
    }

    /** @return list<array{device: string, orders: int, revenue: float}> */
    public function devices(): array
    {
        return $this->paid()->toBase()
            ->selectRaw("coalesce(nullif(device_type, ''), 'unknown') as device, count(*) as orders, sum(total) as revenue")
            ->groupBy('device')->orderByDesc('revenue')->get()
            ->map(fn ($r) => ['device' => (string) $r->device, 'orders' => (int) $r->orders, 'revenue' => round((float) $r->revenue, 2)])
            ->all();
    }

    /** @return list<array{country: string, orders: int, revenue: float}> by billing country (BD when not given) */
    public function countries(int $limit = 15): array
    {
        $totals = [];
        $this->paid()->select(['id', 'total', 'billing'])->lazyById(500)->each(function (Order $order) use (&$totals) {
            $c = strtoupper((string) (((array) $order->billing)['country'] ?? '')) ?: 'BD';
            $totals[$c] ??= ['country' => $c, 'orders' => 0, 'revenue' => 0.0];
            $totals[$c]['orders']++;
            $totals[$c]['revenue'] += (float) $order->total;
        });
        usort($totals, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return array_slice(array_map(fn ($r) => ['revenue' => round($r['revenue'], 2)] + $r, $totals), 0, $limit);
    }

    public static function rate(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }
}
