<?php

namespace App\Services\Tracking\Platforms;

use Illuminate\Http\Client\Response;

/**
 * One ad/analytics platform. Events use our canonical names (Facebook's standard names)
 * and canonical data: value, currency, items[{id, name, category, price, quantity}],
 * order_id, coupon, search_term, content_name, method.
 */
abstract class Platform
{
    abstract public function name(): string;

    /** The browser tag is configured. */
    abstract public function browserReady(): bool;

    /** Server-side sending is configured. */
    abstract public function serverReady(): bool;

    /** Does this platform get this event from the server? */
    public function sendsFromServer(string $event): bool
    {
        return $this->eventName($event) !== null;
    }

    abstract public function eventName(string $event): ?string;

    /** JavaScript for the browser tag, or null to skip. */
    abstract public function browserCall(string $event, array $data, string $eventId): ?string;

    /** @return array{0: array, 1: Response} payload (without secrets) and the answer */
    abstract public function send(string $event, array $data, string $eventId, array $identity): array;

    protected static function js(mixed $value): string
    {
        return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected static function money(mixed $value): float
    {
        return round((float) $value, 2);
    }
}
