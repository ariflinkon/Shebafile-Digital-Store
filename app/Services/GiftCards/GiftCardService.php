<?php

namespace App\Services\GiftCards;

use App\Models\GiftCard;
use App\Models\Order;
use App\Models\User;
use App\Notifications\GiftCardIssued;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Gift cards: issued when a gift-card product is paid (or by staff), spent at checkout,
 * given back when the order that spent them is cancelled or refunded.
 */
class GiftCardService
{
    /** Amount of the card that can pay for $due (BDT). */
    public function usable(GiftCard $card, float $due): float
    {
        return $card->problem() ? 0.0 : round(min((float) $card->balance, max(0, $due)), 2);
    }

    /** Take $amount off the card for an order being placed (inside the checkout transaction). */
    public function charge(GiftCard $card, Order $order, float $amount): void
    {
        $card = GiftCard::query()->lockForUpdate()->findOrFail($card->id);
        if ($card->problem() || (float) $card->balance + 0.001 < $amount) {
            throw ValidationException::withMessages(['gift_card' => __('checkout.gift_card.changed')]);
        }
        $card->decrement('balance', $amount);
        $card->transactions()->create(['order_id' => $order->id, 'amount' => -$amount, 'note' => 'order']);
    }

    /**
     * Before an order is paid again after a failed attempt: take back the gift card amount the failure returned to
     * the card, so the retry cannot be paid with a smaller total while the card keeps its balance. False when the
     * card cannot cover it any more (spent elsewhere, expired, disabled).
     */
    public function reclaim(Order $order): bool
    {
        $due = round((float) $order->gift_card_total, 2);
        if ($due <= 0) {
            return true;
        }

        return DB::transaction(function () use ($order, $due) {
            $rows = DB::table('gift_card_transactions')->where('order_id', $order->id)
                ->groupBy('gift_card_id')->selectRaw('gift_card_id, sum(amount) as net')->get();
            $held = round($rows->sum(fn ($row) => max(0, -(float) $row->net)), 2);
            $missing = round($due - $held, 2);
            if ($missing <= 0) {
                return true;
            }
            $card = $rows->isNotEmpty() ? GiftCard::query()->lockForUpdate()->find($rows->first()->gift_card_id) : null;
            if (! $card || $card->problem() || (float) $card->balance + 0.001 < $missing) {
                return false;
            }
            $card->decrement('balance', $missing);
            $card->transactions()->create(['order_id' => $order->id, 'amount' => -$missing, 'note' => 'order_retry']);

            return true;
        });
    }

    /** Cancelled / failed / refunded order: give back what it took from gift cards; disable cards it bought. */
    public function orderVoided(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $spent = DB::table('gift_card_transactions')->where('order_id', $order->id)
                ->groupBy('gift_card_id')->selectRaw('gift_card_id, sum(amount) as net')->get();
            foreach ($spent as $row) {
                if ((float) $row->net < 0) {
                    $card = GiftCard::query()->lockForUpdate()->find($row->gift_card_id);
                    $card?->increment('balance', -(float) $row->net);
                    $card?->transactions()->create(['order_id' => $order->id, 'amount' => -(float) $row->net, 'note' => 'order_'.$order->status]);
                }
            }

            if ($order->status === 'refunded' || $order->status === 'cancelled') {
                GiftCard::query()->where('order_id', $order->id)->update(['status' => 'disabled']);
            }
        });
    }

    /** One card per gift-card product unit in a paid order, e-mailed to the buyer. Safe to run twice. */
    public function issueForOrder(Order $order): int
    {
        $order->loadMissing('items.product');
        $issued = 0;
        foreach ($order->items as $item) {
            if ($item->product?->type !== 'gift_card' || GiftCard::query()->where('order_item_id', $item->id)->exists()) {
                continue;
            }
            $value = (float) ($item->product->meta['gift_value'] ?? $item->unit_price);
            for ($i = 0; $i < max(1, $item->quantity); $i++) {
                $card = GiftCard::create([
                    'initial_value' => $value,
                    'purchaser_id' => $order->user_id,
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'sender_name' => $order->customer_name,
                    'expires_at' => ($days = (int) setting('gift_cards.valid_days', 365)) > 0 ? now()->addDays($days) : null,
                    'locale' => $order->locale,
                ]);
                $issued++;
                if ($order->created_via !== 'import' && $order->customer_email) {
                    Notification::route('mail', $order->customer_email)->notify(new GiftCardIssued($card, forBuyer: true));
                }
            }
        }

        return $issued;
    }

    /** Send the card to someone (by the buyer from their account, or by staff). */
    public function send(GiftCard $card, string $email, ?string $name = null, ?string $message = null, ?string $from = null): void
    {
        $card->update([
            'recipient_email' => mb_strtolower(trim($email)),
            'recipient_name' => $name,
            'message' => $message,
            'sender_name' => $from ?? $card->sender_name,
            'sent_at' => now(),
        ]);
        Notification::route('mail', $card->recipient_email)->notify(new GiftCardIssued($card));
    }

    /** Staff correction: add (positive) or remove (negative) balance. */
    public function adjust(GiftCard $card, float $amount, string $note, ?User $staff = null): void
    {
        DB::transaction(function () use ($card, $amount, $note, $staff) {
            $card = GiftCard::query()->lockForUpdate()->findOrFail($card->id);
            $amount = max($amount, -(float) $card->balance);
            $card->increment('balance', $amount);
            $card->transactions()->create(['amount' => $amount, 'note' => $note, 'user_id' => $staff?->id]);
        });
    }

    /** Cards a customer can see: bought by them or sent to their (verified) e-mail. */
    public function forUser(User $user)
    {
        return GiftCard::query()->where(fn ($q) => $q->where('purchaser_id', $user->id)
            ->when($user->hasVerifiedEmail(), fn ($q) => $q->orWhere('recipient_email', mb_strtolower($user->email))))
            ->latest('id')->get();
    }
}
