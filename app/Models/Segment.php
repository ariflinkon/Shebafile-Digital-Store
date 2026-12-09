<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A saved group of customers, built from rules, e.g. "bought AutoCAD course" + "spent ≥ ৳2000"
 * + "no order in 90 days". Consent for the channel is added when a campaign is sent.
 */
class Segment extends Model
{
    public const RULES = [
        'bought_product', 'not_bought_product', 'bought_category', 'total_spent_gte', 'orders_count_gte',
        'no_order_in_days', 'ordered_in_days', 'registered_in_days', 'locale', 'country', 'source', 'abandoned_cart',
    ];

    protected $fillable = ['name', 'description', 'rules', 'match'];

    protected $attributes = ['match' => 'all'];

    protected function casts(): array
    {
        return ['rules' => 'array'];
    }

    /** Customers in this segment. */
    public function users(): Builder
    {
        $query = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'customer'))->where('status', User::STATUS_ACTIVE);
        $rules = array_values(array_filter((array) $this->rules, fn ($r) => in_array($r['type'] ?? null, self::RULES, true)));
        if (! $rules) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($rules) {
            foreach ($rules as $rule) {
                $method = $this->match === 'any' ? 'orWhere' : 'where';
                $q->{$method}(fn (Builder $inner) => self::apply($inner, $rule['type'], $rule['value'] ?? null));
            }
        });
    }

    public static function apply(Builder $q, string $type, mixed $value): void
    {
        $paid = fn ($o) => $o->whereIn('status', Order::PAID_STATUSES);
        $ids = array_map('intval', (array) $value);

        match ($type) {
            'bought_product' => $q->whereHas('orders', fn ($o) => $paid($o)->whereHas('items', fn ($i) => $i->whereIn('product_id', $ids))),
            'not_bought_product' => $q->whereDoesntHave('orders', fn ($o) => $paid($o)->whereHas('items', fn ($i) => $i->whereIn('product_id', $ids))),
            'bought_category' => $q->whereHas('orders', fn ($o) => $paid($o)->whereHas('items.product.categories', fn ($c) => $c->whereIn('categories.id', $ids))),
            // The amount is written as a number (not bound) so SQLite compares numbers, not text.
            'total_spent_gte' => $q->whereRaw('(select coalesce(sum(total), 0) from orders where orders.user_id = users.id and orders.status in (?, ?) and orders.deleted_at is null) >= '
                .sprintf('%.2F', (float) $value), Order::PAID_STATUSES),
            'orders_count_gte' => $q->has('orders', '>=', max(1, (int) $value), 'and', fn ($o) => $paid($o)),
            'no_order_in_days' => $q->whereDoesntHave('orders', fn ($o) => $paid($o)->where('created_at', '>=', now()->subDays((int) $value))),
            'ordered_in_days' => $q->whereHas('orders', fn ($o) => $paid($o)->where('created_at', '>=', now()->subDays((int) $value))),
            'registered_in_days' => $q->where('created_at', '>=', now()->subDays((int) $value)),
            'locale' => $q->where('locale', (string) $value),
            'country' => $q->where('country', strtoupper((string) $value)),
            'source' => $q->where('source', (string) $value),
            'abandoned_cart' => $q->whereExists(fn ($s) => $s->selectRaw('1')->from('abandoned_carts')
                ->whereColumn('abandoned_carts.email', 'users.email')->whereNull('recovered_at')),
            default => null,
        };
    }
}
