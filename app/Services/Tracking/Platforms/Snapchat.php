<?php

namespace App\Services\Tracking\Platforms;

use App\Services\Tracking\Identity;
use Illuminate\Support\Facades\Http;

/** Snap Pixel + Conversions API (v3), deduplicated by event_id / client_dedup_id. */
class Snapchat extends Platform
{
    protected const MAP = [
        'PageView' => 'PAGE_VIEW',
        'ViewContent' => 'VIEW_CONTENT',
        'ViewCategory' => 'LIST_VIEW',
        'Search' => 'SEARCH',
        'AddToCart' => 'ADD_CART',
        'AddToWishlist' => 'ADD_TO_WISHLIST',
        'InitiateCheckout' => 'START_CHECKOUT',
        'AddPaymentInfo' => 'ADD_BILLING',
        'Purchase' => 'PURCHASE',
        'Lead' => 'SIGN_UP',
        'CompleteRegistration' => 'SIGN_UP',
    ];

    public function name(): string
    {
        return 'snapchat';
    }

    public function browserReady(): bool
    {
        return (bool) setting('tracking.snapchat_enabled') && filled(setting('tracking.snapchat_pixel_id'));
    }

    public function serverReady(): bool
    {
        return $this->browserReady() && filled(setting('tracking.snapchat_access_token'));
    }

    public function eventName(string $event): ?string
    {
        return $event === 'PageView' ? null : (self::MAP[$event] ?? null);
    }

    public function browserCall(string $event, array $data, string $eventId): ?string
    {
        $name = self::MAP[$event] ?? null;
        if (! $name || $event === 'PageView') {
            return null;
        }
        $items = $data['items'] ?? [];
        $props = array_filter([
            'price' => isset($data['value']) ? self::money($data['value']) : null,
            'currency' => $data['currency'] ?? null,
            'item_ids' => $items ? array_map(fn ($i) => (string) $i['id'], $items) : null,
            'number_items' => $items ? array_sum(array_map(fn ($i) => (int) ($i['quantity'] ?? 1), $items)) : null,
            'transaction_id' => $data['order_id'] ?? null,
            'search_string' => $data['search_term'] ?? null,
            'client_dedup_id' => $eventId,
        ], fn ($v) => $v !== null);

        return 'snaptr('.self::js('track').','.self::js($name).','.self::js((object) $props).');';
    }

    public function send(string $event, array $data, string $eventId, array $identity): array
    {
        $items = $data['items'] ?? [];
        $phone = Identity::phoneDigits($identity['phone'] ?? null);
        $payload = ['data' => [[
            'event_name' => $this->eventName($event),
            'action_source' => 'WEB',
            'event_time' => time(),
            'event_id' => $eventId,
            'event_source_url' => $identity['url'] ?? url('/'),
            'user_data' => array_filter([
                'em' => ($em = Identity::hash($identity['email'] ?? null)) ? [$em] : null,
                'ph' => ($ph = Identity::hash($phone)) ? [$ph] : null,
                'external_id' => ($ex = Identity::hash($identity['external_id'] ?? null)) ? [$ex] : null,
                'client_ip_address' => $identity['ip'] ?? null,
                'client_user_agent' => $identity['user_agent'] ?? null,
                'sc_click_id' => $identity['sccid'] ?? null,
                'sc_cookie1' => $identity['scid'] ?? null,
            ]),
            'custom_data' => (object) array_filter([
                'currency' => $data['currency'] ?? null,
                'value' => isset($data['value']) ? self::money($data['value']) : null,
                'content_ids' => $items ? array_map(fn ($i) => (string) $i['id'], $items) : null,
                'num_items' => $items ? (string) array_sum(array_map(fn ($i) => (int) ($i['quantity'] ?? 1), $items)) : null,
                'order_id' => $data['order_id'] ?? null,
                'search_string' => $data['search_term'] ?? null,
            ], fn ($v) => $v !== null),
        ]]];

        $response = Http::timeout(10)->acceptJson()
            ->post('https://tr.snapchat.com/v3/'.rawurlencode((string) setting('tracking.snapchat_pixel_id')).'/events?access_token='.urlencode((string) setting('tracking.snapchat_access_token')), $payload);

        return [$payload, $response];
    }
}
