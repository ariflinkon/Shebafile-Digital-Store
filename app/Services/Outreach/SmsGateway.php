<?php

namespace App\Services\Outreach;

use App\Jobs\SendMarketingMessage;
use App\Models\MarketingMessage;
use App\Models\Order;
use App\Models\SmsDevice;
use App\Models\SmsInbox;
use App\Models\SmsMessage;
use App\Models\SmsOptout;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Own SMS / WhatsApp gateway, no third-party provider (same design and API as GeckoX):
 *  - the site queues messages here;
 *  - the owner's Android phone (SMS app with the SIM) and WhatsApp server fetch them, send them and report back;
 *  - replies arrive in the inbox; STOP / বন্ধ opts the number out of all marketing.
 *
 * SMS and WhatsApp are for marketing (abandoned carts, campaigns, automations), never for delivery or sign-in codes.
 * Each sender has its own per-minute and per-day limit; several senders share the queue.
 */
class SmsGateway
{
    public const CHANNELS = ['sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    /** A paid order counts as "bought from" a message when it comes within this many days of it. */
    public const PURCHASE_WINDOW_DAYS = 7;

    public function enabled(string $channel = 'sms'): bool
    {
        return (bool) setting($channel === 'whatsapp' ? 'sms.whatsapp_enabled' : 'sms.enabled', false);
    }

    /** Bangladesh numbers become 8801XXXXXXXXX; other numbers keep their digits (country code included). */
    public static function normalize(?string $phone): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if ($d === '') {
            return null;
        }
        if (preg_match('/^01[3-9]\d{8}$/', $d)) {
            return '88'.$d;
        }
        if (preg_match('/^8801[3-9]\d{8}$/', $d)) {
            return $d;
        }
        if (preg_match('/^00(\d{8,15})$/', $d, $m)) {
            return $m[1];
        }

        return strlen($d) >= 8 && strlen($d) <= 15 ? $d : null;
    }

    public function isOptedOut(string $phone): bool
    {
        return SmsOptout::query()->where('phone', self::normalize($phone))->exists();
    }

    /**
     * Put a message in the queue. Returns null when it must not be sent (bad number, channel off, or a marketing
     * message to someone who replied STOP).
     *
     * @param  array{channel?: string, related?: Model, user?: User|int|null, send_after?: Carbon, now?: bool, force?: bool, expires_at?: Carbon}  $options
     */
    public function queue(string $to, string $body, string $purpose = 'marketing', array $options = []): ?SmsMessage
    {
        $phone = self::normalize($to);
        $purpose = array_key_exists($purpose, SmsMessage::PRIORITY) ? $purpose : 'marketing';
        $channel = ($options['channel'] ?? 'sms') === 'whatsapp' ? 'whatsapp' : 'sms';
        $body = trim($body);
        if (! $phone || $body === '' || (! $this->enabled($channel) && empty($options['force']))) {
            return null;
        }
        if ($purpose === 'marketing') {
            if ($this->isOptedOut($phone)) {
                return null;
            }
            if ($footer = trim((string) t(setting('sms.marketing_footer')))) {
                $body .= "\n".$footer;
            }
        }

        $related = $options['related'] ?? null;
        $user = $options['user'] ?? null;

        return SmsMessage::create([
            'uuid' => (string) Str::uuid(),
            'channel' => $channel,
            'to' => $phone,
            'body' => mb_substr($body, 0, $channel === 'whatsapp' ? 4000 : 1530),
            'purpose' => $purpose,
            'priority' => SmsMessage::PRIORITY[$purpose],
            'status' => 'queued',
            'user_id' => $user instanceof User ? $user->id : $user,
            'related_type' => $related instanceof Model ? $related->getMorphClass() : null,
            'related_id' => $related instanceof Model ? $related->getKey() : null,
            'parts' => $channel === 'sms' ? SmsMessage::partsFor($body) : 1,
            'send_after' => $options['send_after'] ?? null,
            'skip_quiet_hours' => ! empty($options['now']),
            'expires_at' => $options['expires_at'] ?? now()->addHours(max(1, (int) setting('sms.ttl_hours', 48))),
        ]);
    }

    // ------------------------------------------------------------------ sender side (phone / WhatsApp server)

    /**
     * Hand the next messages to a sender, within its limits. Claimed messages are "sending" until the sender reports;
     * if it never does, maintain() puts them back in the queue.
     *
     * @return Collection<int, SmsMessage>
     */
    public function claim(SmsDevice $device, int $max = 10): Collection
    {
        $channel = $device->channel ?: 'sms';
        if (! $this->enabled($channel) || ! $device->is_active) {
            return collect();
        }
        $now = now();
        $room = min(
            max(1, min(50, $max, (int) setting('sms.claim_batch', 5))),
            $device->per_minute - $device->sentSince($now->copy()->subMinute()),
            $device->per_day - $device->sentSince($now->copy()->startOfDay()),
        );
        if ($room <= 0) {
            return collect();
        }

        // Marketing only from a sender that allows it, and outside quiet hours unless the admin pressed "Send now".
        $quiet = $this->quietHours();
        $ids = SmsMessage::query()
            ->where('status', 'queued')
            ->where('channel', $channel)
            ->where(fn ($q) => $q->where('purpose', 'transactional')->when($device->allow_marketing, fn ($q) => $q->orWhere(
                fn ($q) => $q->where('purpose', 'marketing')->when($quiet, fn ($q) => $q->where('skip_quiet_hours', true))
            )))
            ->where(fn ($q) => $q->whereNull('sms_device_id')->orWhere('sms_device_id', $device->id))
            ->where(fn ($q) => $q->whereNull('send_after')->orWhere('send_after', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->orderBy('priority')->orderBy('id')
            ->limit($room)->pluck('id');
        if ($ids->isEmpty()) {
            return collect();
        }

        // Two senders can poll at the same moment: only rows still "queued" are taken, marked with this claim's token.
        $token = Str::random(32);
        SmsMessage::query()->whereIn('id', $ids)->where('status', 'queued')->update([
            'status' => 'sending', 'sms_device_id' => $device->id, 'claim_token' => $token, 'claimed_at' => $now,
            'attempts' => DB::raw('attempts + 1'), 'updated_at' => $now,
        ]);

        return SmsMessage::query()->where('claim_token', $token)->orderBy('priority')->orderBy('id')->get();
    }

    /** sent | delivered | read (WhatsApp) | failed, reported by the sender that holds the message. False for unknown ids. */
    public function report(SmsDevice $device, string $uuid, string $status, ?string $error = null, ?Carbon $at = null): bool
    {
        $msg = SmsMessage::query()->where('uuid', $uuid)->where('sms_device_id', $device->id)->first();
        if (! $msg || $msg->status === 'cancelled') {
            return false;
        }
        $at ??= now();

        switch ($status) {
            case 'sent':
                if (in_array($msg->status, ['sending', 'queued'], true)) {
                    $msg->forceFill(['status' => 'sent', 'sent_at' => $at, 'error' => null])->save();
                }
                break;
            case 'delivered':
                $msg->forceFill(['status' => 'delivered', 'sent_at' => $msg->sent_at ?? $at, 'delivered_at' => $at, 'error' => null])->save();
                if (($related = $msg->related) instanceof MarketingMessage && ! $related->delivered_at) {
                    $related->forceFill(['delivered_at' => $at])->save();
                }
                break;
            case 'read':
                // WhatsApp blue ticks: read implies delivered. A campaign message counts as opened.
                $msg->forceFill(['status' => 'delivered', 'sent_at' => $msg->sent_at ?? $at, 'delivered_at' => $msg->delivered_at ?? $at, 'read_at' => $msg->read_at ?? $at, 'error' => null])->save();
                $related = $msg->related;
                if ($related instanceof MarketingMessage && (! $related->opened_at || ! $related->delivered_at)) {
                    $related->forceFill(['opened_at' => $related->opened_at ?? $at, 'delivered_at' => $related->delivered_at ?? $at])->save();
                }
                break;
            case 'failed':
                $this->failOrRetry($msg, $error ?: 'Failed on the sender');
                break;
            default:
                return false;
        }

        return true;
    }

    /** Store a message a sender received; STOP / START words change marketing consent on SMS and WhatsApp. */
    public function receive(SmsDevice $device, string $from, string $body, ?Carbon $at = null): SmsInbox
    {
        $phone = self::normalize($from) ?? mb_substr($from, 0, 20);
        $word = mb_strtolower(trim(preg_replace('/[^\p{L}\p{M}\p{N}\s]/u', '', $body)));
        $action = null;
        if (in_array($word, $this->keywords('sms.stop_keywords', 'stop,unsubscribe,বন্ধ'), true)) {
            SmsOptout::query()->firstOrCreate(['phone' => $phone], ['source' => 'reply']);
            SmsMessage::query()->where('to', $phone)->where('purpose', 'marketing')->where('status', 'queued')
                ->update(['status' => 'cancelled', 'error' => 'Opted out', 'updated_at' => now()]);
            $this->users($phone)->update(['phone_marketing_consent' => false]);
            $action = 'unsubscribed';
        } elseif (in_array($word, $this->keywords('sms.start_keywords', 'start,চালু'), true)) {
            SmsOptout::query()->where('phone', $phone)->delete();
            $action = 'resubscribed';
        }

        return SmsInbox::create(['sms_device_id' => $device->id, 'from' => $phone, 'body' => mb_substr($body, 0, 2000), 'received_at' => $at ?? now(), 'action' => $action]);
    }

    /** Accounts with this number, however it was typed (01…, 8801…, +8801…). */
    protected function users(string $phone)
    {
        $variants = [$phone, '+'.$phone];
        if (str_starts_with($phone, '880')) {
            $variants[] = substr($phone, 2);
        }

        return User::query()->whereIn('phone', $variants);
    }

    // ------------------------------------------------------------------ housekeeping (scheduled every minute)

    /** @return array{released: int, expired: int} */
    public function maintain(): array
    {
        $released = 0;
        $timeout = now()->subMinutes(max(1, (int) setting('sms.claim_timeout_minutes', 10)));
        SmsMessage::query()->where('status', 'sending')->where('claimed_at', '<', $timeout)->limit(500)->get()
            ->each(function (SmsMessage $m) use (&$released) {
                $this->failOrRetry($m, 'The sender did not report back in time');
                $released++;
            });
        $expired = SmsMessage::query()->where('status', 'queued')->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->update(['status' => 'failed', 'error' => 'Expired before a sender could send it', 'updated_at' => now()]);

        return ['released' => $released, 'expired' => $expired];
    }

    public function failOrRetry(SmsMessage $msg, string $error): void
    {
        $max = max(1, (int) setting('sms.max_attempts', 3));
        // A number that is not on WhatsApp will not be on it a minute later either.
        if ($msg->attempts < $max && $error !== 'NOT_ON_WHATSAPP') {
            $msg->forceFill([
                'status' => 'queued', 'sms_device_id' => null, 'claim_token' => null, 'error' => mb_substr($error, 0, 250),
                'send_after' => now()->addMinutes(2 ** max(0, $msg->attempts)),   // 2, 4, 8… minutes
            ])->save();

            return;
        }
        $msg->forceFill(['status' => 'failed', 'claim_token' => null, 'error' => mb_substr($error, 0, 250)])->save();
        $related = $msg->related;
        if ($related instanceof MarketingMessage) {
            $related->forceFill(['status' => 'failed', 'error' => mb_substr($error, 0, 250)])->save();
        }
    }

    /** Marketing SMS / WhatsApp wait during the quiet hours in Settings → Marketing. */
    public function quietHours(): bool
    {
        return SendMarketingMessage::quietHoursLeft() > 0;
    }

    /**
     * Why a queued message has not gone out yet, for the Outbox; null when nothing holds it back.
     *
     * @param  array<string, bool>  $senders  ['any' => an active sender, 'marketing' => one that also sends marketing]
     */
    public function waitReason(SmsMessage $m, array $senders): ?string
    {
        $name = $m->channel === 'whatsapp' ? 'WhatsApp number' : 'SMS phone';
        if (! $this->enabled($m->channel)) {
            return "Sending {$m->channel} is switched off in Settings → SMS & WhatsApp.";
        }
        if (empty($senders['any'])) {
            return "No active $name to send it.";
        }
        if ($m->purpose !== 'marketing') {
            return null;
        }
        if (empty($senders['marketing'])) {
            return "Your $name has \"Also send marketing\" switched off.";
        }
        if (! $m->skip_quiet_hours && $this->quietHours()) {
            return 'Quiet hours: goes out after '.sprintf('%02d:00', (int) setting('marketing.quiet_end')).'. Press "Send now" to send it at once.';
        }

        return null;
    }

    /** @return list<string> */
    protected function keywords(string $key, string $default): array
    {
        return array_values(array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), explode(',', (string) setting($key, $default)))));
    }

    /**
     * Credit a paid order to the SMS and WhatsApp messages sent to the buyer (same number or account) in the last
     * few days, so the reports show who bought. Never throws: a report must never break a payment.
     */
    public function creditPurchase(Order $order): int
    {
        try {
            $phone = self::normalize($order->customer_phone);
            if (! $phone && ! $order->user_id) {
                return 0;
            }
            $at = $order->paid_at ?? now();

            return SmsMessage::query()
                ->whereNull('purchased_at')->whereNotNull('sent_at')
                ->whereBetween('sent_at', [$at->copy()->subDays(self::PURCHASE_WINDOW_DAYS), $at])
                ->where(fn ($q) => $q->when($phone, fn ($q) => $q->orWhere('to', $phone))->when($order->user_id, fn ($q) => $q->orWhere('user_id', $order->user_id)))
                ->update(['purchased_at' => $at, 'order_id' => $order->id]);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
