<?php

namespace App\Services\Tracking\Platforms;

use App\Services\Tracking\Identity;
use Illuminate\Support\Facades\Http;

/** Meta Pixel + Conversions API. Same event_id in both, so Meta counts each event once. */
class Facebook extends Platform
{
    protected const CUSTOM = ['ViewCategory'];

    public function name(): string
    {
        return 'facebook';
    }

    public function browserReady(): bool
    {
        return (bool) setting('tracking.fb_enabled') && filled(setting('tracking.fb_pixel_id'));
    }

    public function serverReady(): bool
    {
        return $this->browserReady() && filled(setting('tracking.fb_access_token'));
    }

    public function eventName(string $event): ?string
    {
        return $event === 'PageView' ? null : $event; // PageView stays in the browser
    }

    public function customData(string $event, array $data): array
    {
        $items = $data['items'] ?? [];

        return array_filter([
            'value' => isset($data['value']) ? self::money($data['value']) : null,
            'currency' => $data['currency'] ?? null,
            'content_ids' => $items ? array_map(fn ($i) => (string) $i['id'], $items) : null,
            'content_type' => $items ? 'product' : null,
            'contents' => $items ? array_map(fn ($i) => ['id' => (string) $i['id'], 'quantity' => (int) ($i['quantity'] ?? 1), 'item_price' => self::money($i['price'] ?? 0)], $items) : null,
            'content_name' => $data['content_name'] ?? ($items[0]['name'] ?? null),
            'content_category' => $data['content_category'] ?? ($items[0]['category'] ?? null),
            'num_items' => $items ? array_sum(array_map(fn ($i) => (int) ($i['quantity'] ?? 1), $items)) : null,
            'order_id' => $data['order_id'] ?? null,
            'search_string' => $data['search_term'] ?? null,
            'status' => $event === 'CompleteRegistration' ? ($data['method'] ?? null) : null,
        ], fn ($v) => $v !== null && $v !== []);
    }

    public function browserCall(string $event, array $data, string $eventId): ?string
    {
        if ($event === 'PageView') {
            return null; // sent by the base code
        }
        $method = in_array($event, self::CUSTOM, true) ? 'trackCustom' : 'track';

        return "fbq('{$method}',".self::js($event).','.self::js((object) $this->customData($event, $data)).','.self::js(['eventID' => $eventId]).');';
    }

    public function userData(array $id): array
    {
        $name = trim((string) ($id['name'] ?? ''));
        $first = $name !== '' ? strtok($name, ' ') : null;
        $last = $name !== '' && str_contains($name, ' ') ? substr($name, strrpos($name, ' ') + 1) : null;

        return array_filter([
            'em' => ($h = Identity::hash($id['email'] ?? null)) ? [$h] : null,
            'ph' => ($h = Identity::hash(Identity::phoneDigits($id['phone'] ?? null))) ? [$h] : null,
            'fn' => ($h = Identity::hash($first)) ? [$h] : null,
            'ln' => ($h = Identity::hash($last)) ? [$h] : null,
            'country' => ($h = Identity::hash($id['country'] ?? null)) ? [$h] : null,
            'external_id' => ($h = Identity::hash($id['external_id'] ?? null)) ? [$h] : null,
            'client_ip_address' => $id['ip'] ?? null,
            'client_user_agent' => $id['user_agent'] ?? null,
            'fbp' => $id['fbp'] ?? null,
            'fbc' => $id['fbc'] ?? null,
        ]);
    }

    public function send(string $event, array $data, string $eventId, array $identity): array
    {
        $payload = array_filter([
            'data' => [[
                'event_name' => $event,
                'event_time' => time(),
                'event_id' => $eventId,
                'action_source' => 'website',
                'event_source_url' => $identity['url'] ?? null,
                'user_data' => $this->userData($identity),
                'custom_data' => (object) $this->customData($event, $data),
            ]],
            'test_event_code' => setting('tracking.fb_test_event_code'),
        ]);

        $url = sprintf('https://graph.facebook.com/%s/%s/events', setting('tracking.fb_graph_version', 'v26.0'), setting('tracking.fb_pixel_id'));
        $response = Http::timeout(10)->acceptJson()->post($url, $payload + ['access_token' => setting('tracking.fb_access_token')]);

        return [$payload, $response];
    }
}
