<?php

namespace App\Services\Affiliates;

use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\Notifications\AffiliateApproved;
use App\Notifications\AffiliatePaid;
use App\Services\Integrations\Payloads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Affiliate program: ?ref=CODE links (last click wins, cookie for N days) and affiliate coupons
 * (a coupon beats a link). Commission = rate % of what the customer paid, held as "pending"
 * for the refund window, then "approved", then "paid" in a payout. Refunds take it back.
 */
class AffiliateService
{
    public const COOKIE = 'sf_ref';

    public static function enabled(): bool
    {
        return feature('affiliates');
    }

    /** ?ref=CODE on any page: remember the affiliate and count the click (once per visit). */
    public function trackVisit(Request $request): ?string
    {
        $code = $request->query('ref');
        if (! static::enabled() || ! is_string($code) || $code === '' || strlen($code) > 40) {
            return null;
        }
        $affiliate = Affiliate::query()->where('code', mb_strtolower($code))->where('status', 'active')->first();
        if (! $affiliate) {
            return null;
        }
        if ($request->hasSession() && $request->session()->get('affiliate_click') !== $affiliate->id && ! visitor()->isBot) {
            $request->session()->put('affiliate_click', $affiliate->id);
            DB::table('affiliates')->where('id', $affiliate->id)->increment('clicks');
        }

        return $affiliate->code;
    }

    /** Which affiliate an order placed now belongs to: [affiliate_id, source] or null. */
    public function attribute(Request $request, ?Coupon $coupon, string $email, ?User $customer): ?array
    {
        if (! static::enabled()) {
            return null;
        }
        $affiliate = null;
        $source = 'coupon';
        if ($coupon?->affiliate_id) {
            $affiliate = Affiliate::query()->find($coupon->affiliate_id);
        }
        if (! $affiliate && is_string($code = $request->cookie(self::COOKIE)) && $code !== '') {
            $affiliate = Affiliate::query()->where('code', $code)->first();
            $source = 'link';
        }
        if (! $affiliate?->isActive() || $this->isSelfReferral($affiliate, $email, $customer)) {
            return null;
        }

        return ['id' => $affiliate->id, 'source' => $source];
    }

    protected function isSelfReferral(Affiliate $affiliate, string $email, ?User $customer): bool
    {
        $affiliate->loadMissing('user:id,email');

        return ($customer && $customer->id === $affiliate->user_id) || mb_strtolower((string) $affiliate->user?->email) === mb_strtolower($email);
    }

    /** OrderPaid: create the pending commission (once per order). */
    public function recordCommission(Order $order): ?AffiliateCommission
    {
        $meta = $order->meta['affiliate'] ?? null;
        if (! static::enabled() || ! $meta || AffiliateCommission::query()->where('order_id', $order->id)->exists()) {
            return null;
        }
        $affiliate = Affiliate::query()->find($meta['id']);
        if (! $affiliate?->isActive()) {
            return null;
        }
        // Commission on what the customer actually paid, gift-card purchases excluded.
        $giftCards = (float) $order->items()->whereHas('product', fn ($q) => $q->where('type', 'gift_card'))->sum('total');
        $base = round(max(0, (float) $order->total - $giftCards), 2);
        $amount = round($base * $affiliate->rate() / 100, 2);
        if ($amount <= 0) {
            return null;
        }

        return $affiliate->commissions()->create([
            'order_id' => $order->id, 'base_amount' => $base, 'rate' => $affiliate->rate(), 'amount' => $amount,
            'source' => $meta['source'] ?? 'link',
            'status' => (int) setting('affiliates.hold_days', 14) <= 0 ? 'approved' : 'pending',
            'approved_at' => (int) setting('affiliates.hold_days', 14) <= 0 ? now() : null,
        ]);
    }

    /** Refunded / cancelled order: drop the commission, or claw it back from the next payout if it was paid. */
    public function orderVoided(Order $order): void
    {
        foreach (AffiliateCommission::query()->where('order_id', $order->id)->where('source', '!=', 'clawback')->get() as $commission) {
            if (in_array($commission->status, ['pending', 'approved'], true) && ! $commission->payout_id) {
                $commission->update(['status' => 'rejected', 'note' => 'order_'.$order->status]);
            } elseif ($commission->status === 'paid'
                && ! AffiliateCommission::query()->where('order_id', $order->id)->where('source', 'clawback')->exists()) {
                AffiliateCommission::create([
                    'affiliate_id' => $commission->affiliate_id, 'order_id' => $order->id, 'base_amount' => -$commission->base_amount,
                    'rate' => $commission->rate, 'amount' => -$commission->amount, 'status' => 'approved', 'approved_at' => now(),
                    'source' => 'clawback', 'note' => 'order_'.$order->status,
                ]);
            }
        }
    }

    /** Daily: pending commissions past the refund window become payable. */
    public function approveDue(): int
    {
        $days = (int) setting('affiliates.hold_days', 14);

        return AffiliateCommission::query()->where('status', 'pending')->where('created_at', '<=', now()->subDays($days))
            ->whereHas('order', fn ($q) => $q->paid())
            ->update(['status' => 'approved', 'approved_at' => now(), 'updated_at' => now()]);
    }

    public function apply(User $user, array $data): Affiliate
    {
        $affiliate = Affiliate::query()->firstOrNew(['user_id' => $user->id]);
        if ($affiliate->exists && $affiliate->status !== 'rejected') {
            return $affiliate;
        }
        $affiliate->fill([
            'website' => $data['website'] ?? null,
            'promotion_plan' => $data['promotion_plan'] ?? null,
            'payout_method' => $data['payout_method'] ?? null,
            'payout_details' => array_filter(['account' => $data['payout_account'] ?? null, 'name' => $data['payout_name'] ?? null]) ?: null,
            'status' => 'pending',
        ])->setRelation('user', $user)->save();
        webhook('affiliate.applied', fn () => ['id' => $affiliate->id, 'code' => $affiliate->code, 'status' => $affiliate->status,
            'website' => $affiliate->website, 'promotion_plan' => $affiliate->promotion_plan, 'customer' => Payloads::customer($user)]);

        if (setting('affiliates.auto_approve', false)) {
            $this->approve($affiliate);
        }

        return $affiliate;
    }

    public function approve(Affiliate $affiliate): void
    {
        $affiliate->update(['status' => 'active', 'approved_at' => $affiliate->approved_at ?? now()]);
        $affiliate->loadMissing('user');
        if ($affiliate->user) {
            $affiliate->user->notify(new AffiliateApproved($affiliate));
        }
    }

    /** The affiliate asks to be paid their balance (at least the minimum, one open request at a time). */
    public function requestPayout(Affiliate $affiliate): AffiliatePayout
    {
        // Locked, so two clicks (or two tabs) at the same moment cannot open two requests.
        return DB::transaction(function () use ($affiliate) {
            $affiliate = Affiliate::query()->whereKey($affiliate->getKey())->lockForUpdate()->firstOrFail();
            $balance = $affiliate->balance();
            $minimum = (float) setting('affiliates.min_payout', 500);
            if ($balance < $minimum) {
                throw ValidationException::withMessages(['payout' => __('affiliates.payout_minimum', ['amount' => money($minimum, 'BDT', false)])]);
            }
            if (! $affiliate->payout_method || ! $affiliate->payout_details) {
                throw ValidationException::withMessages(['payout' => __('affiliates.payout_details_missing')]);
            }
            if ($affiliate->payouts()->where('status', 'requested')->exists()) {
                throw ValidationException::withMessages(['payout' => __('affiliates.payout_pending')]);
            }

            return $affiliate->payouts()->create([
                'amount' => $balance, 'method' => $affiliate->payout_method, 'details' => $affiliate->payout_details, 'status' => 'requested',
            ]);
        });
    }

    /** Staff sent the money: the payout takes every approved, unpaid commission. */
    public function markPaid(AffiliatePayout $payout, ?string $reference, ?User $staff = null): void
    {
        DB::transaction(function () use ($payout, $reference, $staff) {
            $ids = AffiliateCommission::query()->where('affiliate_id', $payout->affiliate_id)
                ->where('status', 'approved')->whereNull('payout_id')->lockForUpdate()->pluck('id');
            $amount = round((float) AffiliateCommission::query()->whereIn('id', $ids)->sum('amount'), 2);
            AffiliateCommission::query()->whereIn('id', $ids)->update(['status' => 'paid', 'payout_id' => $payout->id, 'updated_at' => now()]);
            $payout->update([
                'amount' => $amount, 'status' => 'paid', 'reference' => $reference, 'paid_at' => now(), 'processed_by' => $staff?->id,
                'method' => $payout->method ?? $payout->affiliate->payout_method,
                'details' => $payout->details ?? $payout->affiliate->payout_details,
            ]);
        });
        $payout->affiliate->loadMissing('user');
        $payout->affiliate->user?->notify(new AffiliatePaid($payout->fresh()));
    }

    /** Numbers for the affiliate dashboard. */
    public function stats(Affiliate $affiliate): array
    {
        $rows = $affiliate->commissions()->selectRaw('status, count(*) as c, sum(amount) as s')->where('source', '!=', 'clawback')
            ->groupBy('status')->get()->keyBy('status');
        $orders = (int) $rows->whereIn('status', ['pending', 'approved', 'paid'])->sum('c');

        return [
            'clicks' => $affiliate->clicks,
            'orders' => $orders,
            'conversion' => $affiliate->clicks ? round($orders / $affiliate->clicks * 100, 1) : 0.0,
            'pending' => round((float) ($rows['pending']->s ?? 0), 2),
            'balance' => $affiliate->balance(),
            'paid' => round((float) $affiliate->payouts()->where('status', 'paid')->sum('amount'), 2),
        ];
    }
}
