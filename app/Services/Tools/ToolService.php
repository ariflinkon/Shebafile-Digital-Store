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

    /**
     * Active tools as plain arrays (cache never holds models).
     *
     * @return array<int, array{slug: string, name: array, summary: ?array, icon: string, type: string, featured: bool}>
     */
    public static function cards(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, fn () => Tool::query()->active()->ordered()
            ->get(['slug', 'name', 'summary', 'icon', 'type', 'is_featured'])
            ->map(fn (Tool $t) => ['slug' => $t->slug, 'name' => $t->name, 'summary' => $t->summary, 'icon' => $t->icon, 'type' => $t->type, 'featured' => $t->is_featured])
            ->all());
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
        if (! $tool->isPaid()) {
            return ['kind' => 'free', 'until' => null];
        }
        if (! $user) {
            return null;
        }
        $subscription = ToolSubscription::query()->current()->where('user_id', $user->id)->where('tool_id', $tool->id)->orderByDesc('ends_at')->first();
        $unlock = ToolUnlock::query()->current()->where('user_id', $user->id)->where('tool_id', $tool->id)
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
     * A pending order for an unlock ("unlock") or a plan ("plan:{id}"), paid through the store's gateway (EPS).
     */
    public function order(Tool $tool, User $user, string $option, Request $request): Order
    {
        abort_unless($tool->is_active && $tool->isPaid(), 404);

        if ($option === 'unlock') {
            abort_unless((float) $tool->unlock_price > 0, 404);
            $price = (float) $tool->unlock_price;
            $item = ['kind' => self::UNLOCK, 'name' => $tool->title().' · '.$this->unlockLabel($tool), 'meta' => ['tool_id' => $tool->id, 'hours' => $tool->unlock_hours]];
        } elseif (preg_match('/^plan:(\d+)$/', $option, $m)) {
            $plan = ToolPlan::query()->where('tool_id', $tool->id)->where('is_active', true)->findOrFail((int) $m[1]);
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
        foreach ($order->items()->whereIn('kind', [self::UNLOCK, self::PLAN])->get() as $item) {
            $tool = Tool::query()->find($item->meta['tool_id'] ?? null);
            if (! $tool) {
                continue;
            }
            if ($item->kind === self::UNLOCK) {
                if (ToolUnlock::query()->where('order_id', $order->id)->where('tool_id', $tool->id)->exists()) {
                    continue;
                }
                $hours = (int) ($item->meta['hours'] ?? $tool->unlock_hours);
                ToolUnlock::create([
                    'user_id' => $order->user_id, 'tool_id' => $tool->id, 'order_id' => $order->id, 'amount' => $item->total,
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

    public function unlockLabel(Tool $tool): string
    {
        return $tool->unlock_hours > 0
            ? trans_choice('tools.unlock_hours', $tool->unlock_hours, ['n' => bn_digits($tool->unlock_hours)])
            : __('tools.unlock_forever');
    }
}
