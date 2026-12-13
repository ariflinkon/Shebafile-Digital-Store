<?php

namespace App\Services\Tools;

use App\Models\Order;
use App\Models\Tool;
use App\Models\ToolPlan;
use App\Models\ToolSubscription;
use App\Models\ToolUnlock;
use App\Models\User;
use App\Services\Tracking\Identity;
use App\Support\CurrencyManager;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Tool access (free, one-time unlock, 1/3/6-month plan), orders for it, and the cached card list. */
class ToolService
{
    public const CACHE_KEY = 'tools.cards';

    /** Item kinds on orders. */
    public const UNLOCK = 'tool_unlock';

    public const PLAN = 'tool_plan';

    public const EXPORT = 'tool_export';

    /**
     * Active tools as plain arrays (cache never holds models): cards, the header mega menu, the footer and the
     * customer dashboard all read this.
     *
     * @return array<int, array{slug: string, name: array, summary: ?array, icon: string, custom_icon: ?string, type: string, export_fee_enabled: bool, featured: bool, is_featured: bool, category_ids: list<int>}>
     */
    public static function cards(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, fn () => Tool::query()->active()->ordered()
            ->get(['slug', 'name', 'summary', 'icon', 'custom_icon', 'type', 'export_fee_enabled', 'export_price', 'export_formats', 'is_featured', 'category_ids'])
            ->map(fn (Tool $t) => [
                'slug' => $t->slug, 'name' => $t->name, 'summary' => $t->summary, 'icon' => $t->icon,
                'custom_icon' => $t->customIconUrl(), 'type' => $t->type, 'export_fee_enabled' => $t->hasExportFee(),
                'featured' => (bool) $t->is_featured, 'is_featured' => (bool) $t->is_featured,
                'category_ids' => array_values(array_map('intval', (array) $t->category_ids)),
            ])
            ->all());
    }

    /** Free / Pro / Paid-export label key for a card (tools.badge.*). */
    public static function badge(array $card): string
    {
        return match (true) {
            $card['type'] === 'paid' => 'pro',
            (bool) ($card['export_fee_enabled'] ?? false) => 'export',
            default => 'free',
        };
    }

    /** Featured tools for the footer (falls back to the first ones). */
    public static function featured(int $limit = 4): array
    {
        $cards = self::cards();
        $featured = array_values(array_filter($cards, fn ($c) => $c['featured']));

        return array_slice($featured ?: $cards, 0, $limit);
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * What the visitor may use: null when the details are locked.
     *
     * @return array{kind: string, until: ?Carbon}|null
     */
    public function access(Tool $tool, ?User $user): ?array
    {
        $access = $this->detailsAccess($tool, $user);

        return $access ? $access + ['export_unlocked' => $this->exportUnlocked($tool, $user, $access)] : null;
    }

    /**
     * Exports (PDF / Excel / Word) are open: no export fee, or a current export unlock, or full paid access.
     *
     * @param  array{kind: string, until: ?Carbon}|null|false  $access  details access when already known
     */
    public function exportUnlocked(Tool $tool, ?User $user, array|null|false $access = false): bool
    {
        if (! $tool->hasExportFee()) {
            return true;
        }
        if (! $user) {
            return false;
        }
        $access = $access === false ? $this->detailsAccess($tool, $user) : $access;
        if ($access && $access['kind'] !== 'free') {
            return true; // a paid unlock or plan includes exports
        }

        return ToolUnlock::query()->current()->where('scope', 'export')->where('user_id', $user->id)->where('tool_id', $tool->id)->exists();
    }

    /** @return array{kind: string, until: ?Carbon}|null */
    protected function detailsAccess(Tool $tool, ?User $user): ?array
    {
        if (! $tool->isPaid()) {
            return ['kind' => 'free', 'until' => null];
        }
        if (! $user) {
            return null;
        }
        $subscription = ToolSubscription::query()->current()->where('user_id', $user->id)->where('tool_id', $tool->id)->orderByDesc('ends_at')->first();
        $unlock = ToolUnlock::query()->current()->full()->where('user_id', $user->id)->where('tool_id', $tool->id)
            ->orderByRaw('expires_at is null desc')->orderByDesc('expires_at')->first();

        $options = array_filter([
            $subscription ? ['kind' => 'plan', 'until' => $subscription->ends_at] : null,
            $unlock ? ['kind' => 'unlock', 'until' => $unlock->expires_at] : null,
        ]);
        if (! $options) {
            return null;
        }
        // The one that lasts longest (null = for good).
        usort($options, fn ($a, $b) => ($b['until'] ? $b['until']->timestamp : PHP_INT_MAX) <=> ($a['until'] ? $a['until']->timestamp : PHP_INT_MAX));

        return $options[0];
    }

    /**
     * A pending order for an unlock ("unlock"), a plan ("plan:{id}") or exports only ("export"), paid through the
     * store's gateway (EPS). Every option must cost something: a 0 ৳ order could never reach the gateway.
     */
    public function order(Tool $tool, User $user, string $option, Request $request): Order
    {
        abort_unless($tool->is_active, 404);

        if ($option === 'export') {
            abort_unless($tool->hasExportFee(), 404);
            $price = (float) $tool->export_price;
            $formats = implode(' / ', array_map(fn ($f) => Tool::EXPORT_FORMATS[$f], $tool->exportFormats()));
            $item = ['kind' => self::EXPORT, 'name' => $tool->title().' · '.__('tools.export.item', ['formats' => $formats]), 'meta' => ['tool_id' => $tool->id, 'hours' => $tool->export_hours]];
        } elseif ($option === 'unlock') {
            abort_unless($tool->isPaid() && (float) $tool->unlock_price > 0, 404);
            $price = (float) $tool->unlock_price;
            $item = ['kind' => self::UNLOCK, 'name' => $tool->title().' · '.$this->unlockLabel($tool), 'meta' => ['tool_id' => $tool->id, 'hours' => $tool->unlock_hours]];
        } elseif (preg_match('/^plan:(\d+)$/', $option, $m)) {
            abort_unless($tool->isPaid(), 404);
            $plan = ToolPlan::query()->where('tool_id', $tool->id)->where('is_active', true)->where('price', '>', 0)->findOrFail((int) $m[1]);
            $price = (float) $plan->price;
            $item = ['kind' => self::PLAN, 'name' => $tool->title().' · '.trans_choice('tools.months', $plan->months, ['n' => bn_digits($plan->months)]), 'meta' => ['tool_id' => $tool->id, 'plan_id' => $plan->id, 'months' => $plan->months]];
        } else {
            throw new InvalidArgumentException('Unknown tool option.');
        }

        $currency = app(CurrencyManager::class);
        $display = $currency->current();

        return DB::transaction(function () use ($tool, $user, $request, $price, $item, $currency, $display) {
            $order = Order::create([
                'checkout_token' => (string) Str::uuid(),
                'user_id' => $user->id,
                'status' => 'pending',
                'currency' => 'BDT',
                'display_currency' => $display,
                'exchange_rate' => $display === 'BDT' ? 1 : ($currency->get($display)['rate'] ?? null),
                'subtotal' => $price,
                'discount_total' => 0,
                'total' => $price,
                'customer_name' => $user->name,
                'customer_email' => $user->email,
                'customer_phone' => $user->phone,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                'locale' => app()->getLocale(),
                'created_via' => 'tools',
                'meta' => ['tool' => $tool->slug, 'tracking' => Arr::except(Identity::fromRequest($request, $user), ['email', 'phone', 'name'])],
            ]);
            $order->items()->create($item + ['product_id' => null, 'quantity' => 1, 'unit_price' => $price, 'total' => $price, 'sku' => 'TOOL-'.strtoupper($tool->slug)]);

            return $order;
        });
    }

    /** After payment: give the access each tool item on the order paid for (safe to run twice). */
    public function grantForOrder(Order $order): void
    {
        if (! $order->user_id) {
            return;
        }
        foreach ($order->items()->whereIn('kind', [self::UNLOCK, self::PLAN, self::EXPORT])->get() as $item) {
            $tool = Tool::query()->find($item->meta['tool_id'] ?? null);
            if (! $tool) {
                continue;
            }
            if ($item->kind === self::UNLOCK || $item->kind === self::EXPORT) {
                $scope = $item->kind === self::EXPORT ? 'export' : 'full';
                if (ToolUnlock::query()->where('order_id', $order->id)->where('tool_id', $tool->id)->where('scope', $scope)->exists()) {
                    continue;
                }
                $hours = (int) ($item->meta['hours'] ?? ($scope === 'export' ? $tool->export_hours : $tool->unlock_hours));
                ToolUnlock::create([
                    'user_id' => $order->user_id, 'tool_id' => $tool->id, 'order_id' => $order->id, 'scope' => $scope, 'amount' => $item->total,
                    'expires_at' => $hours > 0 ? now()->addHours($hours) : null,
                ]);

                continue;
            }
            if (ToolSubscription::query()->where('order_id', $order->id)->where('tool_id', $tool->id)->exists()) {
                continue;
            }
            // A new plan starts when the current one ends, so buying early never loses days.
            $current = ToolSubscription::query()->current()->where('user_id', $order->user_id)->where('tool_id', $tool->id)->max('ends_at');
            $starts = $current ? Carbon::parse($current) : now();
            $months = (int) ($item->meta['months'] ?? 1);
            ToolSubscription::create([
                'user_id' => $order->user_id, 'tool_id' => $tool->id, 'tool_plan_id' => $item->meta['plan_id'] ?? null, 'order_id' => $order->id,
                'months' => $months, 'amount' => $item->total, 'starts_at' => $starts, 'ends_at' => $starts->copy()->addMonthsNoOverflow($months),
            ]);
        }
    }

    /** Refunded or cancelled: the access goes too. */
    public function orderVoided(Order $order): void
    {
        ToolUnlock::query()->where('order_id', $order->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        ToolSubscription::query()->where('order_id', $order->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function exportLabel(Tool $tool): string
    {
        return $tool->export_hours > 0
            ? trans_choice('tools.unlock_hours', $tool->export_hours, ['n' => bn_digits($tool->export_hours)])
            : __('tools.unlock_forever');
    }

    /**
     * Tools to suggest to a customer on their dashboard: first the ones linked to categories they bought from, then
     * featured / common ones. Paid tools they can already use are moved to the end.
     *
     * @return list<array>
     */
    public function suggestedFor(User $user, int $limit = 6): array
    {
        $cards = self::cards();
        if ($cards === []) {
            return [];
        }
        $bought = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('category_product', 'category_product.product_id', '=', 'order_items.product_id')
            ->where('orders.user_id', $user->id)->whereIn('orders.status', Order::PAID_STATUSES)
            ->distinct()->pluck('category_product.category_id')->map(fn ($id) => (int) $id)->all();
        if ($bought) {
            // Parent categories count too (a tool for "Engineering" fits a buyer of "Engineering → AutoCAD").
            $bought = array_values(array_unique(array_merge($bought, DB::table('categories')->whereIn('id', $bought)->whereNotNull('parent_id')->pluck('parent_id')->map(fn ($id) => (int) $id)->all())));
        }

        $scored = [];
        foreach (array_values($cards) as $i => $card) {
            $related = $bought && array_intersect($bought, $card['category_ids'] ?? []);
            $card['related'] = (bool) $related;
            $scored[] = [($related ? 0 : ($card['is_featured'] ? 1 : 2)), $i, $card];
        }
        usort($scored, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_slice(array_column($scored, 2), 0, $limit);
    }

    public function unlockLabel(Tool $tool): string
    {
        return $tool->unlock_hours > 0
            ? trans_choice('tools.unlock_hours', $tool->unlock_hours, ['n' => bn_digits($tool->unlock_hours)])
            : __('tools.unlock_forever');
    }
}
