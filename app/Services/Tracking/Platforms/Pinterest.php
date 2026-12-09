<?php

namespace App\Services\Tracking\Platforms;

use App\Services\Tracking\Identity;
use Illuminate\Support\Facades\Http;

/** Pinterest Tag + Conversions API (v5), deduplicated by event_id. */
class Pinterest extends Platform
{
    protected const MAP = [
        'PageView' => 'page_visit',
        'ViewContent' => 'page_visit',
        'ViewCategory' => 'view_category',
        'Search' => 'search',
        'AddToCart' => 'add_to_cart',
        'AddToWishlist' => 'add_to_wishlist',
        'InitiateCheckout' => 'initiate_checkout',
        'AddPaymentInfo' => 'add_payment_info',
        'Purchase' => 'checkout',
        'Lead' => 'lead',
        'CompleteRegistration' => 'signup',
    ];

    /** Browser tag names differ a little from the API names. */
    protected const TAG = [
        'page_visit' => 'pagevisit', 'view_category' => 'viewcategory', 'search' => 'search', 'add_to_cart' => 'addtocart',
        'checkout' => 'checkout', 'lead' => 'lead', 'signup' => 'signup',
    ];

    public function name(): string
    {
        return 'pinterest';
    }

    public function browserReady(): bool
    {
        return (bool) setting('tracking.pinterest_enabled') && filled(setting('tracking.pinterest_tag_id'));
    }

    public function serverReady(): bool
    {
        return $this->browserReady() && filled(setting('tracking.pinterest_ad_account_id')) && filled(setting('tracking.pinterest_access_token'));
    }

    public function eventName(string $event): ?string
    {
        return $event === 'PageView' ? null : (self::MAP[$event] ?? null); // page visits come from the tag itself
    }

    protected function customData(array $data): array
    {
        $items = $data['items'] ?? [];

        return array_filter([
            'currency' => $data['currency'] ?? null,
            'value' => isset($data['value']) ? (string) self::money($data['value']) : null,
            'content_ids' => $items ? array_map(fn ($i) => (string) $i['id'], $items) : null,
            'contents' => $items ? array_map(fn ($i) => ['item_price' => (string) self::money($i['price'] ?? 0), 'quantity' => (int) ($i['quantity'] ?? 1)], $items) : null,
            'num_items' => $items ? array_sum(array_map(fn ($i) => (int) ($i['quantity'] ?? 1), $items)) : null,
            'order_id' => $data['order_id'] ?? null,
            'search_string' => $data['search_term'] ?? null,
        ], fn ($v) => $v !== null);
    }

    public function browserCall(string $event, array $data, string $eventId): ?string
    {
        $tag = self::TAG[self::MAP[$event] ?? ''] ?? null;
        if (! $tag || $event === 'PageView') {
            return null;
        }
        $items = $data['items'] ?? [];
        $props = array_filter([
            'event_id' => $eventId,
            'value' => isset($data['value']) ? self::money($data['value']) : null,
            'currency' => $data['currency'] ?? null,
            'order_id' => $data['order_id'] ?? null,
            'order_quantity' => $items ? array_sum(array_map(fn ($i) => (int) ($i['quantity'] ?? 1), $items)) : null,
            'search_query' => $data['search_term'] ?? null,
            'line_items' => $items ? array_map(fn ($i) => ['product_id' => (string) $i['id'], 'product_name' => $i['name'] ?? null, 'product_price' => self::money($i['price'] ?? 0), 'product_quantity' => (int) ($i['quantity'] ?? 1)], $items) : null,
        ], fn ($v) => $v !== null);

        return 'pintrk('.self::js('track').','.self::js($tag).','.self::js((object) $props).');';
    }

    public function send(string $event, array $data, string $eventId, array $identity): array
    {
        $phone = Identity::phoneDigits($identity['phone'] ?? null);
        $payload = ['data' => [[
            'event_name' => $this->eventName($event),
            'action_source' => 'web',
            'event_time' => time(),
            'event_id' => $eventId,
            'event_source_url' => $identity['url'] ?? url('/'),
            'user_data' => array_filter([
                'em' => ($em = Identity::hash($identity['email'] ?? null)) ? [$em] : null,
                'ph' => ($ph = Identity::hash($phone)) ? [$ph] : null,
                'external_id' => ($ex = Identity::hash($identity['external_id'] ?? null)) ? [$ex] : null,
                'client_ip_address' => $identity['ip'] ?? null,
                'client_user_agent' => $identity['user_agent'] ?? null,
                'click_id' => $identity['epik'] ?? null,
            ]),
            'custom_data' => (object) $this->customData($data),
        ]]];

        $url = 'https://api.pinterest.com/v5/ad_accounts/'.rawurlencode((string) setting('tracking.pinterest_ad_account_id')).'/events'
            .(setting('tracking.pinterest_test_mode') ? '?test=true' : '');
        $response = Http::timeout(10)->acceptJson()->withToken((string) setting('tracking.pinterest_access_token'))->post($url, $payload);

        return [$payload, $response];
    }
}
