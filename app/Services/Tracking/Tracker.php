<?php

namespace App\Services\Tracking;

use App\Jobs\SendTrackingEvent;
use App\Models\Order;
use App\Models\Product;
use App\Services\Checkout\CartLine;
use App\Services\Tracking\Platforms\Facebook;
use App\Services\Tracking\Platforms\Google;
use App\Services\Tracking\Platforms\Pinterest;
use App\Services\Tracking\Platforms\Platform;
use App\Services\Tracking\Platforms\Snapchat;
use App\Services\Tracking\Platforms\TikTok;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sends one event to every configured platform: in the browser (pixel/tag, rendered on
 * the next page view) and from the server (queued), with one shared event_id.
 *
 *   app(Tracker::class)->track('AddToCart', Tracker::productData($product), identity: Identity::fromRequest($request));
 */
class Tracker
{
    public const SESSION_KEY = 'tracking.queue';

    /** @return array<string, Platform> */
    public function platforms(): array
    {
        return ['facebook' => new Facebook, 'google' => new Google, 'tiktok' => new TikTok, 'pinterest' => new Pinterest, 'snapchat' => new Snapchat];
    }

    public function platform(string $name): ?Platform
    {
        return $this->platforms()[$name] ?? null;
    }

    public function enabled(string $event): bool
    {
        return in_array($event, (array) setting('tracking.events', []), true);
    }

    public function anyBrowser(): bool
    {
        return collect($this->platforms())->contains(fn (Platform $p) => $p->browserReady());
    }

    public static function eventId(string $event): string
    {
        return Str::kebab($event).'-'.Str::uuid();
    }

    /** Browser + server. Returns the event id ('' when the event is switched off). */
    public function track(string $event, array $data, ?string $eventId = null, array $identity = [], ?Order $order = null,
        bool $browser = true, bool $server = true): string
    {
        if (! $this->enabled($event)) {
            return '';
        }
        $eventId ??= self::eventId($event);

        if ($browser) {
            $this->browser($event, $data, $eventId);
        }
        if ($server) {
            $this->server($event, $data, $eventId, $identity, $order);
        }

        return $eventId;
    }

    /** Queue a browser event; the layout prints it on the next page that renders. */
    public function browser(string $event, array $data, string $eventId): void
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        if (request()->hasSession()) {
            request()->session()->push(self::SESSION_KEY, ['event' => $event, 'data' => $data, 'id' => $eventId]);
        }
    }

    public function server(string $event, array $data, string $eventId, array $identity, ?Order $order = null): void
    {
        if (! ($identity['consent'] ?? true)) {
            return; // visitor declined tracking cookies
        }
        foreach ($this->platforms() as $platform) {
            if ($platform->serverReady() && $platform->sendsFromServer($event)) {
                SendTrackingEvent::dispatch($platform->name(), $event, $data, $eventId, $identity, $order?->id);
            }
        }
    }

    /** Browser events waiting to be printed (taken out of the session). */
    public function pullBrowserEvents(): array
    {
        return request()->hasSession() ? (array) request()->session()->pull(self::SESSION_KEY, []) : [];
    }

    /** JavaScript for queued events, for every platform with a browser tag. */
    public function browserScript(array $events): string
    {
        $lines = [];
        foreach ($events as $e) {
            foreach ($this->platforms() as $platform) {
                if ($platform->browserReady() && ($js = $platform->browserCall($e['event'], $e['data'], $e['id']))) {
                    $lines[] = $js;
                }
            }
        }

        return implode("\n", $lines);
    }

    // ── Canonical event data ────────────────────────────────────────────────

    public static function item(Product $product, ?float $price = null, int $quantity = 1): array
    {
        return array_filter([
            'id' => (string) ($product->sku ?: $product->id),
            'name' => t($product->name, 'en') ?: t($product->name),
            'category' => $product->relationLoaded('categories') ? t($product->categories->first()?->name, 'en') ?: null : null,
            'price' => round($price ?? $product->price(), 2),
            'quantity' => $quantity,
        ], fn ($v) => $v !== null);
    }

    public static function productData(Product $product): array
    {
        $item = self::item($product);

        return ['value' => $item['price'], 'currency' => 'BDT', 'items' => [$item], 'content_name' => $item['name']];
    }

    /** @param  Collection<int, CartLine>  $lines */
    public static function cartData(Collection $lines, float $discount = 0): array
    {
        $items = $lines->map(fn (CartLine $l) => self::item($l->product, $l->unitPrice, $l->quantity))->values()->all();

        return ['value' => round(max(0, $lines->sum(fn (CartLine $l) => $l->total()) - $discount), 2), 'currency' => 'BDT', 'items' => $items];
    }

    public static function orderData(Order $order): array
    {
        $order->loadMissing('items.product');
        $items = $order->items->map(fn ($i) => $i->product
            ? self::item($i->product, (float) $i->unit_price, (int) $i->quantity)
            : ['id' => 'item-'.$i->id, 'name' => $i->name, 'price' => (float) $i->unit_price, 'quantity' => (int) $i->quantity])->values()->all();

        return array_filter([
            'value' => round((float) $order->total, 2),
            'currency' => $order->currency ?: 'BDT',
            'items' => $items,
            'order_id' => $order->number,
            'coupon' => $order->coupon_codes ? implode(',', $order->coupon_codes) : null,
        ], fn ($v) => $v !== null);
    }

    /** The Purchase event id is fixed per order, so the browser and server copies match. */
    public static function purchaseEventId(Order $order): string
    {
        return 'purchase-'.$order->number;
    }
}
