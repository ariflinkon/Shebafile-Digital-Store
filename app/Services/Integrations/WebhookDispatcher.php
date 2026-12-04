<?php

namespace App\Services\Integrations;

use App\Jobs\SendWebhook;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Queues a delivery for every active webhook that listens to the event. The payload is only
 * built when someone listens, and a failure here never breaks the order or the request.
 */
class WebhookDispatcher
{
    public const CACHE_KEY = 'webhooks.active';

    /** @param  array|Closure(): array  $data */
    public function dispatch(string $event, array|Closure $data): int
    {
        try {
            $hooks = collect(Cache::remember(self::CACHE_KEY, 600, fn () => Webhook::query()->where('is_active', true)->get(['id', 'events'])->toArray()))
                ->filter(fn (array $h) => in_array('*', $h['events'] ?? [], true) || in_array($event, $h['events'] ?? [], true));
            if ($hooks->isEmpty()) {
                return 0;
            }
            $data = $data instanceof Closure ? $data() : $data;

            foreach ($hooks as $hook) {
                if ($delivery = $this->record(Webhook::query()->find($hook['id']), $event, $data)) {
                    DB::afterCommit(fn () => SendWebhook::dispatch($delivery->id));
                }
            }

            return $hooks->count();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** Admin "Send test": a `ping` delivered right now, so the result shows at once. */
    public function test(Webhook $hook): WebhookDelivery
    {
        $delivery = $this->record($hook, 'ping', ['message' => 'Test from '.t(setting('general.site_name')), 'webhook' => $hook->name]);
        try {
            SendWebhook::dispatchSync($delivery->id);
        } catch (Throwable) {
            // the delivery row holds the error
        }

        return $delivery->refresh();
    }

    /** Send an old delivery again (same id, so receivers can de-duplicate). */
    public function resend(WebhookDelivery $delivery): void
    {
        $delivery->update(['status' => 'queued', 'error' => null]);
        SendWebhook::dispatch($delivery->id);
    }

    protected function record(?Webhook $hook, string $event, array $data): ?WebhookDelivery
    {
        $uuid = (string) Str::uuid();

        return $hook?->deliveries()->create([
            'uuid' => $uuid,
            'event' => $event,
            'payload' => ['id' => $uuid, 'event' => $event, 'created_at' => now()->toIso8601String(), 'data' => $data],
            'status' => 'queued',
        ]);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
