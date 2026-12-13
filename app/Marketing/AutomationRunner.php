<?php

namespace App\Marketing;

use App\Models\AbandonedCart;
use App\Models\Automation;
use App\Models\Entitlement;
use App\Models\MarketingMessage;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Finds who is due for each active automation and queues their message. Runs every
 * minute (0-minute "order paid" automations also run straight from the payment, see RunInstantOrderAutomations); every automation sends at most once per order / cart / customer.
 * Only events from the last two days past the delay are looked at, so turning an
 * automation on never mails the whole history.
 */
class AutomationRunner
{
    protected const WINDOW_MINUTES = 2 * 24 * 60;

    public function __construct(protected MarketingSender $sender) {}

    /** @return array<int, int> automation id => messages queued */
    public function run(): array
    {
        $result = [];
        Automation::query()->where('is_active', true)->with('template')->get()
            ->each(function (Automation $automation) use (&$result) {
                $result[$automation->id] = $this->runOne($automation);
            });

        return $result;
    }

    public function runOne(Automation $automation): int
    {
        if (! $automation->template || $automation->template->channel !== $automation->channel) {
            return 0;
        }
        $queued = 0;
        foreach ($this->candidates($automation) as $subject) {
            if ($this->queueFor($automation, $subject)) {
                $queued++;
            }
        }

        return $queued;
    }

    /** @return Collection<int, Model> */
    public function candidates(Automation $automation): Collection
    {
        $delay = max(0, $automation->delay_minutes);
        $due = now()->subMinutes($delay);
        $from = $due->copy()->subMinutes(self::WINDOW_MINUTES);
        $conditions = (array) $automation->conditions;
        $productIds = array_map('intval', (array) ($conditions['product_ids'] ?? []));
        $minTotal = (float) ($conditions['min_total'] ?? 0);

        $query = match ($automation->trigger) {
            'cart_abandoned' => AbandonedCart::query()->whereNull('recovered_at')
                ->where('updated_at', '<=', now()->subMinutes(max($delay, (int) setting('marketing.abandoned_after_minutes', 30))))
                ->where('updated_at', '>=', $from)
                ->when($minTotal > 0, fn ($q) => $q->where('value', '>=', $minTotal)),
            'payment_pending' => Order::query()->whereIn('status', ['pending', 'failed'])
                ->whereBetween('created_at', [$from, $due])
                ->when($minTotal > 0, fn ($q) => $q->where('total', '>=', $minTotal))
                ->when($productIds, fn ($q) => $q->whereHas('items', fn ($i) => $i->whereIn('product_id', $productIds))),
            'order_paid' => Order::query()->paid()->where('created_via', '!=', 'import')
                ->whereBetween('paid_at', [$from, $due])
                ->when($minTotal > 0, fn ($q) => $q->where('total', '>=', $minTotal))
                ->when($productIds, fn ($q) => $q->whereHas('items', fn ($i) => $i->whereIn('product_id', $productIds))),
            // delay = how long before the access ends
            'access_expiring' => Entitlement::query()->whereNull('revoked_at')
                ->where('expires_at', '>', now())->where('expires_at', '<=', now()->addMinutes($delay))
                ->when($productIds, fn ($q) => $q->whereIn('product_id', $productIds)),
            'win_back' => User::query()->where('status', User::STATUS_ACTIVE)
                ->whereHas('orders', fn ($o) => $o->paid())
                ->whereDoesntHave('orders', fn ($o) => $o->paid()->where('paid_at', '>', $due))
                ->whereHas('orders', fn ($o) => $o->paid()->where('paid_at', '>=', $from)),
            default => null,
        };
        if (! $query) {
            return collect();
        }

        $this->excludeAlreadySent($query, $automation);
        if (! $query->getModel() instanceof User) {
            $query->with('user');
        }
        $subjects = $query->limit(1000)->get();

        // Abandoned carts with product conditions: lines are JSON, so filter here.
        if ($automation->trigger === 'cart_abandoned' && $productIds) {
            $subjects = $subjects->filter(fn (AbandonedCart $c) => array_intersect($productIds, array_column($c->lines, 'product_id')));
        }

        return $subjects->values();
    }

    /** A just-paid order fits an order_paid automation's conditions (for instant, 0-minute automations). */
    public function matchesOrder(Automation $automation, Order $order): bool
    {
        if ($automation->trigger !== 'order_paid' || ! $automation->template || $automation->template->channel !== $automation->channel
            || ! $order->isPaid() || $order->created_via === 'import') {
            return false;
        }
        $conditions = (array) $automation->conditions;
        $minTotal = (float) ($conditions['min_total'] ?? 0);
        $productIds = array_map('intval', (array) ($conditions['product_ids'] ?? []));

        return (float) $order->total >= $minTotal
            && (! $productIds || $order->items()->whereIn('product_id', $productIds)->exists());
    }

    protected function excludeAlreadySent(Builder $query, Automation $automation): void
    {
        $model = $query->getModel();
        $query->whereNotIn($model->getQualifiedKeyName(), MarketingMessage::query()->select('subject_id')
            ->where('automation_id', $automation->id)->where('subject_type', $model->getMorphClass())->where('channel', $automation->channel));
    }

    public function queueFor(Automation $automation, Model $subject): ?MarketingMessage
    {
        $user = match (true) {
            $subject instanceof User => $subject,
            $subject instanceof Order, $subject instanceof Entitlement => $subject->user,
            $subject instanceof AbandonedCart => $subject->user ?? ($subject->email ? User::query()->where('email', $subject->email)->first() : null),
            default => null,
        };
        // Someone who already bought the same thing since does not need a reminder.
        if ($subject instanceof Order && ! $subject->isPaid() && $this->paidSince($subject)) {
            return null;
        }

        $recipient = $this->sender->recipient($automation->channel, $user, $subject, $automation->require_consent);
        if (! $recipient) {
            return null;
        }

        try {
            return $this->sender->queue([
                'automation_id' => $automation->id,
                'user_id' => $user?->id,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'channel' => $automation->channel,
                'recipient' => $recipient,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null; // another run got there first
        }
    }

    protected function paidSince(Order $order): bool
    {
        return Order::query()->paid()->where('customer_email', $order->customer_email)->where('created_at', '>', $order->created_at)->exists();
    }
}
