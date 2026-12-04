<?php

namespace App\Jobs;

use App\Marketing\MarketingSender;
use App\Models\MarketingMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class SendMarketingMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public int $messageId) {}

    public function handle(MarketingSender $sender): void
    {
        $message = MarketingMessage::query()->find($this->messageId);
        if (! $message) {
            return;
        }

        // No SMS / WhatsApp at night (Bangladesh time): try again when quiet hours end.
        if ($message->channel !== 'email' && ($wait = self::quietHoursLeft())) {
            $this->release($wait);

            return;
        }

        $sender->deliver($message);
    }

    /** Seconds until quiet hours end, or 0 when sending is allowed now. */
    public static function quietHoursLeft(): int
    {
        $start = setting('marketing.quiet_start');
        $end = setting('marketing.quiet_end');
        if ($start === null || $end === null || (int) $start === (int) $end) {
            return 0;
        }
        $now = now();
        $hour = (int) $now->format('G');
        $inQuiet = (int) $start < (int) $end ? $hour >= $start && $hour < $end : $hour >= $start || $hour < $end;
        if (! $inQuiet) {
            return 0;
        }
        $until = $now->copy()->setTime((int) $end, 0);
        if ($until->lte($now)) {
            $until->addDay();
        }

        return (int) $now->diffInSeconds($until);
    }
}
