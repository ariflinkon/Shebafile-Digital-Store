<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;

/**
 * A payment gateway. Adding one (e.g. a second Bangladeshi gateway later) means
 * implementing this interface and registering it in PaymentManager.
 */
interface PaymentGateway
{
    /** Short key stored on payments, e.g. "eps". */
    public function name(): string;

    /** Name shown to customers at checkout. */
    public function title(): string;

    /** Enabled and configured. */
    public function isAvailable(): bool;

    /** "sandbox" or "live". */
    public function mode(): string;

    /**
     * Start a payment and return where to send the customer.
     *
     * @param  array{success: string, fail: string, cancel: string}  $urls
     */
    public function initiate(Payment $payment, Order $order, array $urls): InitiationResult;

    /** Ask the gateway, server to server, what really happened to this payment. */
    public function verify(Payment $payment): VerificationResult;
}
