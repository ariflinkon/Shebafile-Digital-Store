<?php

namespace App\Services\Tracking\Platforms;

use App\Services\Tracking\Identity;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * GA4 (gtag) + Google Ads conversion. GA4 does not deduplicate browser and server events,
 * so only Purchase also goes server-side (Measurement Protocol): GA4 keeps one purchase per
 * transaction_id, and the sale is recorded even if the customer never returns from EPS.
 */
class Google extends Platform
{
    protected const MAP = [
        'PageView' => null,
        'ViewContent' => 'view_item',
        'ViewCategory' => 'view_item_list',
        'Search' => 'search',
        'AddToCart' => 'add_to_cart',
        'AddToWishlist' => 'add_to_wishlist',
        'InitiateCheckout' => 'begin_checkout',
        'AddPaymentInfo' => 'add_payment_info',
        'Purchase' => 'purchase',
        'Lead' => 'generate_lead',
        'CompleteRegistration' => 'sign_up',
    ];

    public function name(): string
    {
        return 'google';
    }

    public function browserReady(): bool
    {
        return ((bool) setting('tracking.ga4_enabled') && filled(setting('tracking.ga4_measurement_id'))) || filled(setting('tracking.gads_id'));
    }

    public function serverReady(): bool
    {
        return (bool) setting('tracking.ga4_enabled') && filled(setting('tracking.ga4_measurement_id')) && filled(setting('tracking.ga4_api_secret'));
    }

    public function eventName(string $event): ?string
    {
        return self::MAP[$event] ?? null;
    }

    public function sendsFromServer(string $event): bool
    {
        return $event === 'Purchase';
    }

    public function params(array $data): array
    {
        return array_filter([
            'currency' => $data['currency'] ?? null,
            'value' => isset($data['value']) ? self::money($data['value']) : null,
            'transaction_id' => $data['order_id'] ?? null,
            'coupon' => $data['coupon'] ?? null,
            'search_term' => $data['search_term'] ?? null,
            'method' => $data['method'] ?? null,
            'item_list_name' => $data['content_name'] ?? null,
            'items' => isset($data['items']) ? array_map(fn ($i) => array_filter([
                'item_id' => (string) $i['id'],
                'item_name' => $i['name'] ?? null,
                'item_category' => $i['category'] ?? null,
                'price' => self::money($i['price'] ?? 0),
                'quantity' => (int) ($i['quantity'] ?? 1),
            ], fn ($v) => $v !== null), $data['items']) : null,
        ], fn ($v) => $v !== null);
    }

    public function browserCall(string $event, array $data, string $eventId): ?string
    {
        $name = $this->eventName($event);
        if (! $name) {
            return null;
        }
        $js = "gtag('event',".self::js($name).','.self::js((object) ($this->params($data) + ['event_id' => $eventId])).');';

        if ($event === 'Purchase' && ($ads = setting('tracking.gads_id')) && ($label = setting('tracking.gads_purchase_label'))) {
            $js .= "gtag('event','conversion',".self::js([
                'send_to' => $ads.'/'.$label,
                'value' => self::money($data['value'] ?? 0),
                'currency' => $data['currency'] ?? 'BDT',
                'transaction_id' => $data['order_id'] ?? $eventId,
            ]).');';
        }

        return $js;
    }

    public function send(string $event, array $data, string $eventId, array $identity): array
    {
        $payload = array_filter([
            'client_id' => $identity['ga_client_id'] ?? ('sf.'.Str::lower(Str::random(10)).'.'.time()),
            'user_id' => $identity['external_id'] ?? null,
            'timestamp_micros' => (int) (microtime(true) * 1_000_000),
            'user_data' => array_filter([
                'sha256_email_address' => ($h = Identity::hash($identity['email'] ?? null)) ? [$h] : null,
                'sha256_phone_number' => ($h = Identity::hash(($p = Identity::phoneDigits($identity['phone'] ?? null)) ? '+'.$p : null)) ? [$h] : null,
            ]) ?: null,
            'events' => [['name' => $this->eventName($event), 'params' => $this->params($data) + ['engagement_time_msec' => 1]]],
        ], fn ($v) => $v !== null);

        $response = Http::timeout(10)->post('https://www.google-analytics.com/mp/collect?'.http_build_query([
            'measurement_id' => setting('tracking.ga4_measurement_id'),
            'api_secret' => setting('tracking.ga4_api_secret'),
        ]), $payload);

        return [$payload, $response];
    }
}
