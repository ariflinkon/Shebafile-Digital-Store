<?php

namespace App\Payments\Gateways;

use App\Models\Order;
use App\Models\Payment;
use App\Payments\InitiationResult;
use App\Payments\PaymentGateway;
use App\Payments\VerificationResult;
use Illuminate\Support\Facades\Cache;

/**
 * Fake gateway for development and tests: a local page with "Pay", "Fail" and
 * "Cancel" buttons. It can never be switched on in production.
 */
class TestGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'test';
    }

    public function title(): string
    {
        return 'Test payment (development only)';
    }

    public function mode(): string
    {
        return 'sandbox';
    }

    public function isAvailable(): bool
    {
        return ! app()->isProduction() && (bool) setting('payments.test_gateway');
    }

    public function initiate(Payment $payment, Order $order, array $urls): InitiationResult
    {
        Cache::put($this->key($payment), ['status' => VerificationResult::PENDING, 'urls' => $urls], now()->addDay());

        return new InitiationResult(route('payment.test', $payment->merchant_transaction_id), 'TEST-'.$payment->id);
    }

    public function verify(Payment $payment): VerificationResult
    {
        $state = Cache::get($this->key($payment), ['status' => VerificationResult::PENDING]);

        return new VerificationResult(
            $state['status'],
            $state['status'] === VerificationResult::SUCCESS ? (float) ($state['amount'] ?? $payment->amount) : null,
            'Test',
            'TEST-'.$payment->id,
            raw: $state,
        );
    }

    /** Used by the test payment page (and by tests) to decide the outcome. */
    public function settle(Payment $payment, string $status, ?float $amount = null): array
    {
        $state = Cache::get($this->key($payment), []);
        $state['status'] = $status;
        $state['amount'] = $amount ?? (float) $payment->amount;
        Cache::put($this->key($payment), $state, now()->addDay());

        return $state['urls'] ?? [];
    }

    protected function key(Payment $payment): string
    {
        return 'test-gateway.'.$payment->merchant_transaction_id;
    }
}
