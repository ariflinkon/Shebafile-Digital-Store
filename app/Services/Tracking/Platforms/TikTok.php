<?php

namespace App\Services\Tracking\Platforms;

use App\Services\Tracking\Identity;
use Illuminate\Support\Facades\Http;

/** TikTok Pixel + Events API, deduplicated by event_id. */
class TikTok extends Platform
{
    protected const MAP = [
        'PageView' => null,
        'ViewContent' => 'ViewContent',
        'ViewCategory' => null,
        'Search' => 'Search',
        'AddToCart' => 'AddToCart',
        'AddToWishlist' => 'AddToWishlist',
        'InitiateCheckout' => 'InitiateCheckout',
        'AddPaymentInfo' => 'AddPaymentInfo',
        'Purchase' => 'CompletePayment',
        'Lead' => 'SubmitForm',
        'CompleteRegistration' => 'CompleteRegistration',
    ];

    public function name(): string
    {
        return 'tiktok';
    }

    public function browserReady(): bool
    {
        return (bool) setting('tracking.tiktok_enabled') && filled(setting('tracking.tiktok_pixel_id'));
    }

    public function serverReady(): bool
    {
        return $this->browserReady() && filled(setting('tracking.tiktok_access_token'));
    }

    public function eventName(string $event): ?string
    {
        return self::MAP[$event] ?? null;
    }

    public function properties(array $data): array
    {
        $items = $data['items'] ?? [];

        return array_filter([
            'contents' => $items ? array_map(fn ($i) => array_filter([
                'content_id' => (string) $i['id'],
                'content_name' => $i['name'] ?? null,
                'content_category' => $i['category'] ?? null,
                'price' => self::money($i['price'] ?? 0),
                'quantity' => (int) ($i['quantity'] ?? 1),
            ], fn ($v) => $v !== null), $items) : null,
            'content_type' => $items ? 'product' : null,
            'currency' => $data['currency'] ?? null,
            'value' => isset($data['value']) ? self::money($data['value']) : null,
            'order_id' => $data['order_id'] ?? null,
            'query' => $data['search_term'] ?? null,
        ], fn ($v) => $v !== null);
    }

    public function browserCall(string $event, array $data, string $eventId): ?string
    {
        $name = $this->eventName($event);

        return $name ? 'ttq.track('.self::js($name).','.self::js((object) $this->properties($data)).','.self::js(['event_id' => $eventId]).');' : null;
    }

    public function send(string $event, array $data, string $eventId, array $identity): array
    {
        $phone = Identity::phoneDigits($identity['phone'] ?? null);
        $payload = array_filter([
            'event_source' => 'web',
            'event_source_id' => setting('tracking.tiktok_pixel_id'),
            'test_event_code' => setting('tracking.tiktok_test_event_code'),
            'data' => [[
                'event' => $this->eventName($event),
                'event_time' => time(),
                'event_id' => $eventId,
                'user' => array_filter([
                    'email' => Identity::hash($identity['email'] ?? null),
                    'phone' => Identity::hash($phone ? '+'.$phone : null),
                    'external_id' => Identity::hash($identity['external_id'] ?? null),
                    'ip' => $identity['ip'] ?? null,
                    'user_agent' => $identity['user_agent'] ?? null,
                    'ttp' => $identity['ttp'] ?? null,
                    'ttclid' => $identity['ttclid'] ?? null,
                ]),
                'page' => array_filter(['url' => $identity['url'] ?? null, 'referrer' => $identity['referrer'] ?? null]),
                'properties' => (object) $this->properties($data),
            ]],
        ]);

        $response = Http::timeout(10)->acceptJson()->withHeaders(['Access-Token' => (string) setting('tracking.tiktok_access_token')])
            ->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', $payload);

        return [$payload, $response];
    }
}
