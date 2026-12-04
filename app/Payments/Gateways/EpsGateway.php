<?php

namespace App\Payments\Gateways;

use App\Models\Order;
use App\Models\Payment;
use App\Payments\InitiationResult;
use App\Payments\PaymentException;
use App\Payments\PaymentGateway;
use App\Payments\VerificationResult;
use App\Support\Phone;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * EPS (Easy Payment System, eps.com.bd): bKash, Nagad, Rocket, Upay, cards and banks.
 *
 * Flow: GetToken (Bearer JWT, cached) → InitializeEPS (returns RedirectURL) →
 * customer pays on EPS → EPS sends the customer back to our success/fail/cancel URL →
 * we always confirm with CheckMerchantTransactionStatus before marking anything paid.
 *
 * Built from EPS's Merchant API Integration Guide V5 (live) / V4 (sandbox).
 * Every call carries an `x-hash` header: Base64(HMAC-SHA512(value, hash key)), where the
 * value is the user name for GetToken and the merchant transaction id otherwise.
 * Credentials live in Admin → Settings → Payments (password and hash key encrypted).
 */
class EpsGateway implements PaymentGateway
{
    public const HOSTS = [
        'sandbox' => 'https://sandboxpgapi.eps.com.bd',
        'live' => 'https://pgapi.eps.com.bd',
    ];

    public function name(): string
    {
        return 'eps';
    }

    public function title(): string
    {
        return t(setting('payments.eps_title')) ?: 'EPS';
    }

    public function mode(): string
    {
        return setting('payments.eps_mode') === 'live' ? 'live' : 'sandbox';
    }

    public function isAvailable(): bool
    {
        return (bool) setting('payments.eps_enabled')
            && filled(setting('payments.eps_merchant_id'))
            && filled(setting('payments.eps_store_id'))
            && filled(setting('payments.eps_username'))
            && filled(setting('payments.eps_password'))
            && filled(setting('payments.eps_hash_key'));
    }

    public function initiate(Payment $payment, Order $order, array $urls): InitiationResult
    {
        $items = $order->items;
        $body = [
            'merchantId' => (string) setting('payments.eps_merchant_id'),
            'storeId' => (string) setting('payments.eps_store_id'),
            'CustomerOrderId' => $order->number,
            'merchantTransactionId' => $payment->merchant_transaction_id,
            'transactionTypeId' => 1, // 1 = web (guide table; the samples send 10, confirm in sandbox)
            'financialEntityId' => 0,
            'transitionStatusId' => 0,
            'totalAmount' => (float) $payment->amount,
            'ipAddress' => $order->ip_address ?: request()?->ip(),
            'version' => '1',
            'successUrl' => $urls['success'],
            'failUrl' => $urls['fail'],
            'cancelUrl' => $urls['cancel'],
            'customerName' => Str::limit($order->customer_name ?: 'Customer', 100, ''),
            'customerEmail' => $order->customer_email,
            'customerAddress' => $order->billing['address_1'] ?? 'Dhaka',
            'customerAddress2' => '',
            'customerCity' => $order->billing['city'] ?? 'Dhaka',
            'customerState' => $order->billing['state'] ?? 'Dhaka',
            'customerPostcode' => $order->billing['postcode'] ?? '1000',
            'customerCountry' => $order->billing['country'] ?? 'BD',
            'customerPhone' => $this->localPhone($order->customer_phone),
            'shipmentName' => '',
            'shipmentAddress' => '',
            'shipmentAddress2' => '',
            'shipmentCity' => '',
            'shipmentState' => '',
            'shipmentPostcode' => '',
            'shipmentCountry' => '',
            'valueA' => $order->number,
            'valueB' => '',
            'valueC' => '',
            'valueD' => '',
            'shippingMethod' => 'NO',
            'noOfItem' => (string) max(1, $items->sum('quantity')),
            'productName' => Str::limit($items->pluck('name')->join(', ') ?: 'Digital product', 250, ''),
            'productProfile' => 'non-physical-goods',
            'productCategory' => 'Digital',
            'ProductList' => $items->map(fn ($item) => [
                'ProductName' => Str::limit($item->name, 250, ''),
                'NoOfItem' => (string) $item->quantity,
                'ProductProfile' => 'non-physical-goods',
                'ProductCategory' => 'Digital',
                'ProductPrice' => (string) $item->unit_price,
            ])->values()->all(),
        ];

        try {
            $response = $this->client($payment->merchant_transaction_id)
                ->post('/v1/EPSEngine/InitializeEPS', $body);
            $data = (array) $response->json();
        } catch (Throwable $e) {
            return new InitiationResult(null, error: $e->getMessage(), raw: ['request' => $this->redact($body)]);
        }

        $redirect = $this->field($data, 'RedirectURL');
        $error = $this->field($data, 'ErrorMessage') ?: ($response->successful() ? null : 'HTTP '.$response->status());

        return new InitiationResult(
            $redirect ?: null,
            $this->field($data, 'TransactionId'),
            $redirect ? null : ($error ?: 'EPS did not return a payment URL.'),
            ['request' => $this->redact($body), 'response' => $data, 'http' => $response->status()],
        );
    }

    public function verify(Payment $payment): VerificationResult
    {
        try {
            $response = $this->client($payment->merchant_transaction_id)
                ->get('/v1/EPSEngine/CheckMerchantTransactionStatus', ['merchantTransactionId' => $payment->merchant_transaction_id]);
            $data = (array) $response->json();
        } catch (Throwable $e) {
            return new VerificationResult(VerificationResult::PENDING, error: $e->getMessage());
        }

        $status = strtolower((string) $this->field($data, 'Status'));

        return new VerificationResult(
            match ($status) {
                'success', 'successful', 'paid', 'completed' => VerificationResult::SUCCESS,
                'failed', 'failure', 'declined' => VerificationResult::FAILED,
                'cancelled', 'canceled', 'cancel' => VerificationResult::CANCELLED,
                default => VerificationResult::PENDING,
            },
            is_numeric($amount = $this->field($data, 'TotalAmount')) ? (float) $amount : null,
            $this->field($data, 'FinancialEntity'),
            $this->field($data, 'EpsTransactionId'),
            $this->field($data, 'ErrorMessage') ?: null,
            $data,
        );
    }

    /** Base64(HMAC-SHA512(value)) with the merchant's hash key. */
    public function hash(string $value): string
    {
        return base64_encode(hash_hmac('sha512', $value, (string) setting('payments.eps_hash_key'), true));
    }

    protected function client(string $hashOf): PendingRequest
    {
        return Http::baseUrl(self::HOSTS[$this->mode()])
            ->acceptJson()->asJson()->timeout(30)->retry(2, 500, throw: false)
            ->withToken($this->token())
            ->withHeaders(['x-hash' => $this->hash($hashOf)]);
    }

    /** Signs in to EPS with the saved credentials (admin "Test connection" button). Throws on failure. */
    public function testConnection(): void
    {
        Cache::forget($this->tokenCacheKey());
        $this->token();
    }

    protected function tokenCacheKey(): string
    {
        return 'eps.token.'.$this->mode().'.'.md5(setting('payments.eps_username').setting('payments.eps_merchant_id'));
    }

    /** Bearer token, cached until shortly before it expires. */
    protected function token(): string
    {
        $username = (string) setting('payments.eps_username');
        $key = $this->tokenCacheKey();

        if ($token = Cache::get($key)) {
            return $token;
        }

        $response = Http::baseUrl(self::HOSTS[$this->mode()])->acceptJson()->asJson()->timeout(20)
            ->withHeaders(['x-hash' => $this->hash($username)])
            ->post('/v1/Auth/GetToken', ['userName' => $username, 'password' => (string) setting('payments.eps_password')]);

        $data = (array) $response->json();
        $token = $this->field($data, 'token');
        if (! $token) {
            throw new PaymentException('EPS sign-in failed: '.($this->field($data, 'errorMessage') ?: 'HTTP '.$response->status()));
        }

        $expires = $this->field($data, 'expireDate');
        $ttl = 50 * 60;
        if ($expires) {
            try {
                $ttl = max(60, now()->diffInSeconds(Carbon::parse($expires), false) - 120);
            } catch (Throwable) {
                // keep the default
            }
        }
        Cache::put($key, $token, (int) min($ttl, 6 * 3600));

        return $token;
    }

    /** Read a response field whatever its casing (EPS mixes PascalCase and camelCase). */
    protected function field(array $data, string $name): mixed
    {
        foreach ($data as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return is_string($value) ? trim($value) : $value;
            }
        }

        return null;
    }

    /** EPS expects the local form 01XXXXXXXXX. */
    protected function localPhone(?string $phone): string
    {
        $phone = Phone::normalize($phone);

        return $phone && str_starts_with($phone, '+880') ? '0'.substr($phone, 4) : (string) $phone;
    }

    protected function redact(array $body): array
    {
        return Arr::except($body, ['customerEmail', 'customerPhone', 'customerAddress']);
    }
}
