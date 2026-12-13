<?php

namespace App\Services\Checkout;

use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentException;
use App\Payments\PaymentGateway;
use App\Payments\PaymentManager;
use App\Payments\VerificationResult;
use App\Services\GiftCards\GiftCardService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Starts payments and settles them. Only a server-to-server verification with
 * the gateway can mark an order paid; return URLs and query strings are never trusted.
 * Settling is idempotent and locked, so a double callback or a callback racing the
 * reconcile job cannot pay an order twice.
 */
class PaymentService
{
    public function __construct(protected PaymentManager $gateways) {}

    /** Create a payment attempt and return the gateway URL to send the customer to. */
    public function start(Order $order, ?string $gatewayName = null): Payment
    {
        if (! $order->isPayable()) {
            throw new PaymentException(__('checkout.not_payable'));
        }

        $gateway = $gatewayName ? $this->gateways->gateway($gatewayName) : $this->gateways->default();
        if (! $gateway || ! $gateway->isAvailable()) {
            throw new PaymentException(__('checkout.no_gateway'));
        }

        // Retrying a failed order: the failure gave its gift card amount back, so take it again first. The order is
        // pending again, so another failure gives it back again (and nothing is paid twice from the card).
        if ($order->status === 'failed') {
            if (! app(GiftCardService::class)->reclaim($order)) {
                throw new PaymentException(__('checkout.gift_card.changed'));
            }
            $order->forceFill(['status' => 'pending'])->save();
        }

        $payment = $order->payments()->create([
            'gateway' => $gateway->name(),
            'mode' => $gateway->mode(),
            'merchant_transaction_id' => $this->newTransactionId(),
            'amount' => $order->total,
            'currency' => 'BDT',
            'ip_address' => request()?->ip(),
        ]);

        $urls = [
            'success' => route('payment.return', [$gateway->name(), 'success', 'ref' => $payment->merchant_transaction_id]),
            'fail' => route('payment.return', [$gateway->name(), 'fail', 'ref' => $payment->merchant_transaction_id]),
            'cancel' => route('payment.return', [$gateway->name(), 'cancel', 'ref' => $payment->merchant_transaction_id]),
        ];

        try {
            $result = $gateway->initiate($payment, $order->loadMissing('items'), $urls);
        } catch (Throwable $e) {
            $payment->update(['status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 250)]);
            $payment->log('error', ['message' => $e->getMessage()]);
            report($e);

            throw new PaymentException(__('checkout.gateway_error'), previous: $e);
        }

        $payment->log('initiate', $result->raw);
        if (! $result->ok()) {
            $payment->update(['status' => 'error', 'error' => mb_substr((string) $result->error, 0, 250)]);

            throw new PaymentException(__('checkout.gateway_error'));
        }

        $payment->update([
            'status' => 'pending',
            'redirect_url' => $result->redirectUrl,
            'gateway_transaction_id' => $result->gatewayTransactionId,
        ]);
        $order->forceFill(['payment_method' => $gateway->name(), 'payment_method_title' => $gateway->title()])->save();

        return $payment;
    }

    /** Ask the gateway and apply the answer. Safe to call any number of times. */
    public function confirm(Payment $payment, string $source = 'callback'): Payment
    {
        if ($payment->isFinal()) {
            return $payment;
        }

        $gateway = $this->gateways->gateway($payment->gateway);
        $result = $gateway->verify($payment);
        $payment->log('verify', ['source' => $source, 'status' => $result->status, 'response' => $result->raw, 'error' => $result->error]);

        return DB::transaction(function () use ($payment, $result, $gateway) {
            /** @var Payment $payment */
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->isFinal()) {
                return $payment;
            }

            $payment->fill([
                'verification' => $result->raw,
                'verified_at' => now(),
                'method' => $result->method ?: $payment->method,
                'gateway_transaction_id' => $result->gatewayTransactionId ?: $payment->gateway_transaction_id,
            ]);

            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

            match ($result->status) {
                VerificationResult::SUCCESS => $this->applySuccess($payment, $order, $result, $gateway),
                VerificationResult::FAILED => $this->applyFailure($payment, $order, 'failed', $result->error),
                VerificationResult::CANCELLED => $this->applyFailure($payment, $order, 'cancelled', $result->error),
                default => $payment->save(),
            };

            return $payment;
        });
    }

    protected function applySuccess(Payment $payment, Order $order, VerificationResult $result, PaymentGateway $gateway): void
    {
        $paid = $result->paidAmount ?? (float) $payment->amount;
        $payment->fill(['status' => 'success', 'paid_amount' => $paid])->save();

        if ($order->isPaid()) {
            // Paid twice (two tabs): keep the order, flag it for a refund.
            $order->addNote(__('checkout.note_duplicate_payment', ['txn' => $payment->merchant_transaction_id]), system: true);

            return;
        }

        // Paid late for an order that had failed meanwhile: its gift card amount was given back, take it again.
        if ($order->status === 'failed' && ! app(GiftCardService::class)->reclaim($order)) {
            $order->forceFill(['status' => 'on_hold'])->save();
            $order->addNote(__('checkout.note_gift_card_reclaim_failed'), system: true);

            return;
        }

        if ($paid + 0.5 < (float) $order->total) {
            $order->forceFill(['status' => 'on_hold'])->save();
            $order->addNote(__('checkout.note_amount_mismatch', ['paid' => $paid, 'total' => $order->total]), system: true);

            return;
        }

        $this->markPaid($order, $gateway->name(), $gateway->title(), $payment->gateway_transaction_id ?: $payment->merchant_transaction_id, $payment->method);
    }

    protected function applyFailure(Payment $payment, Order $order, string $status, ?string $error): void
    {
        $payment->fill(['status' => $status, 'error' => $error ? mb_substr($error, 0, 250) : null])->save();

        if ($order->status === 'pending' && $status === 'failed') {
            $order->forceFill(['status' => 'failed'])->save();
        }
        $order->addNote(__("checkout.note_payment_{$status}", ['txn' => $payment->merchant_transaction_id]), system: true);
    }

    /** Mark an order paid and fire OrderPaid once. Also used for free orders. */
    public function markPaid(Order $order, string $method, string $title, ?string $transactionId = null, ?string $channel = null): void
    {
        if ($order->isPaid()) {
            return;
        }

        $complete = (bool) setting('checkout.auto_complete_digital', true);
        $order->forceFill([
            'status' => $complete ? 'completed' : 'processing',
            'paid_at' => now(),
            'completed_at' => $complete ? now() : null,
            'payment_method' => $method,
            'payment_method_title' => $title.($channel ? " ({$channel})" : ''),
            'transaction_id' => $transactionId,
        ])->save();

        SaleCounters::record($order);

        $order->addNote(__('checkout.note_paid', ['method' => $title.($channel ? " ({$channel})" : ''), 'txn' => $transactionId ?? '—']), system: true);

        DB::afterCommit(fn () => OrderPaid::dispatch($order->fresh()));
    }

    /** Numeric, at least 10 digits (EPS rule), unique per attempt. */
    protected function newTransactionId(): string
    {
        do {
            $id = now()->format('ymdHis').str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } while (Payment::query()->where('merchant_transaction_id', $id)->exists());

        return $id;
    }
}
