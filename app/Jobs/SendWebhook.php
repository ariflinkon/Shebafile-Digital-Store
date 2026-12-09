<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** POST one webhook delivery. Retries with back-off; a webhook that keeps failing is switched off. */
class SendWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 6;

    public function __construct(public int $deliveryId) {}

    public function backoff(): array
    {
        return [60, 300, 1800, 7200, 21600];
    }

    public function handle(): void
    {
        $delivery = WebhookDelivery::query()->with('webhook')->find($this->deliveryId);
        $hook = $delivery?->webhook;
        if (! $delivery || ! $hook || ! $hook->is_active || $delivery->status === 'delivered') {
            return;
        }

        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = now()->timestamp;
        $delivery->increment('attempts');

        try {
            $response = Http::timeout(10)->connectTimeout(5)->withHeaders([
                'Content-Type' => 'application/json',
                'User-Agent' => 'ShebaFile-Webhooks/1.0',
                'X-ShebaFile-Event' => $delivery->event,
                'X-ShebaFile-Delivery' => $delivery->uuid,
                'X-ShebaFile-Signature' => $hook->signature($body, $timestamp),
            ])->withBody($body, 'application/json')->post($hook->url);
        } catch (Throwable $e) {
            $this->markFailed($delivery, null, Str::limit($e->getMessage(), 250));

            throw $e;
        }

        if ($response->successful()) {
            $delivery->update(['status' => 'delivered', 'response_status' => $response->status(),
                'response_body' => Str::limit($response->body(), 2000), 'delivered_at' => now(), 'error' => null]);
            $hook->update(['failures_in_row' => 0, 'last_delivered_at' => now(), 'last_status' => $response->status()]);

            return;
        }

        $this->markFailed($delivery, $response->status(), 'HTTP '.$response->status(), $response->body());

        throw new RuntimeException('Webhook answered HTTP '.$response->status());
    }

    protected function markFailed(WebhookDelivery $delivery, ?int $status, string $error, ?string $body = null): void
    {
        $delivery->update(['status' => 'failed', 'response_status' => $status, 'error' => $error, 'response_body' => $body ? Str::limit($body, 2000) : null]);
        $hook = $delivery->webhook;
        $hook->increment('failures_in_row');
        $hook->update(['last_status' => $status]);
        if ($hook->failures_in_row >= $hook::MAX_FAILURES) {
            $hook->update(['is_active' => false]);
        }
    }
}
