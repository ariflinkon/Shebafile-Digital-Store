<?php

namespace App\Jobs;

use App\Models\TrackingEvent;
use App\Services\Tracking\Tracker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** One server-side event to one platform. Retried a few times; every answer goes to the tracking log. */
class SendTrackingEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(
        public string $platform,
        public string $event,
        public array $data,
        public string $eventId,
        public array $identity,
        public ?int $orderId = null,
    ) {}

    public function handle(Tracker $tracker): void
    {
        $platform = $tracker->platform($this->platform);
        if (! $platform || ! $platform->serverReady()) {
            return;
        }

        try {
            [$payload, $response] = $platform->send($this->event, $this->data, $this->eventId, $this->identity);
        } catch (Throwable $e) {
            $this->log('failed', null, null, ['error' => $e->getMessage()]);
            throw $e;
        }

        $ok = $response->successful();
        $this->log($ok ? 'sent' : 'failed', $payload, $response->status(), $response->json() ?? ['body' => mb_substr($response->body(), 0, 1000)]);

        if (! $ok && $response->serverError()) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }

    protected function log(string $status, ?array $payload, ?int $httpStatus, ?array $response): void
    {
        if (! setting('tracking.debug_log', true) && $status === 'sent') {
            return;
        }

        TrackingEvent::create([
            'platform' => $this->platform,
            'event' => $this->event,
            'event_id' => $this->eventId,
            'order_id' => $this->orderId,
            'status' => $status,
            'http_status' => $httpStatus,
            'payload' => $payload,
            'response' => $response,
        ]);
    }
}
