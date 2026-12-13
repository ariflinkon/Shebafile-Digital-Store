<?php

namespace App\Services\Mail;

use App\Mail\Transports\ApiTransport;
use App\Mail\Transports\BrevoTransport;
use App\Mail\Transports\MailjetTransport;
use App\Mail\Transports\MailtrapTransport;
use App\Mail\Transports\ResendTransport;
use App\Mail\Transports\SenderTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The e-mail API providers (Brevo, Sender.net, Mailjet, Mailtrap, Resend) in the admin's priority order, with
 * daily, monthly and unique-contact limits counted here. When the current provider is at a limit (or answers
 * with a quota error) e-mail goes through the next one: 1st → 2nd → 3rd → 4th → 5th.
 */
class EmailProviders
{
    /** Defaults: free-plan limits (all editable in Admin → E-mail). 0 = no limit. */
    public const PROVIDERS = [
        'brevo' => ['label' => 'Brevo', 'daily' => 300, 'monthly' => 9000, 'contacts' => 2000, 'secrets' => ['brevo_key']],
        'sender' => ['label' => 'Sender.net', 'daily' => 150, 'monthly' => 4000, 'contacts' => 2500, 'secrets' => ['sender_key']],
        'mailjet' => ['label' => 'Mailjet', 'daily' => 200, 'monthly' => 6000, 'contacts' => 1000, 'secrets' => ['mailjet_key', 'mailjet_secret']],
        'mailtrap' => ['label' => 'Mailtrap', 'daily' => 150, 'monthly' => 4000, 'contacts' => 0, 'secrets' => ['mailtrap_key']],
        'resend' => ['label' => 'Resend', 'daily' => 100, 'monthly' => 3000, 'contacts' => 1000, 'secrets' => ['resend_key']],
    ];

    public const SLOTS = [1 => 'Primary', 2 => 'Secondary', 3 => '3rd', 4 => '4th', 5 => '5th'];

    /**
     * Every provider with its settings, in priority order.
     *
     * @return array<string, array{key: string, label: string, enabled: bool, priority: int, daily: int, monthly: int, contacts: int, configured: bool}>
     */
    public static function all(): array
    {
        $saved = (array) setting('mail.providers', []);
        $out = [];
        $order = 0;
        foreach (self::PROVIDERS as $key => $def) {
            $order++;
            $s = (array) ($saved[$key] ?? []);
            $out[$key] = [
                'key' => $key,
                'label' => $def['label'],
                'enabled' => (bool) ($s['enabled'] ?? true),
                'priority' => (int) ($s['priority'] ?? $order),
                'daily' => max(0, (int) ($s['daily_limit'] ?? $def['daily'])),
                'monthly' => max(0, (int) ($s['monthly_limit'] ?? $def['monthly'])),
                'contacts' => max(0, (int) ($s['contact_limit'] ?? $def['contacts'])),
                'configured' => collect($def['secrets'])->every(fn ($secret) => filled(setting('mail.'.$secret))),
            ];
        }
        uasort($out, fn ($a, $b) => [$a['priority'], array_search($a['key'], array_keys(self::PROVIDERS))] <=> [$b['priority'], array_search($b['key'], array_keys(self::PROVIDERS))]);

        return $out;
    }

    /** Providers that can be used at all (switched on and with an API key), in order. */
    public static function chain(): array
    {
        return array_filter(self::all(), fn ($p) => $p['enabled'] && $p['configured']);
    }

    public static function transport(string $provider): ApiTransport
    {
        $key = fn (string $name) => (string) setting('mail.'.$name);

        return match ($provider) {
            'brevo' => new BrevoTransport($key('brevo_key')),
            'sender' => new SenderTransport($key('sender_key')),
            'mailjet' => new MailjetTransport($key('mailjet_key'), $key('mailjet_secret')),
            'mailtrap' => new MailtrapTransport($key('mailtrap_key')),
            'resend' => new ResendTransport($key('resend_key')),
        };
    }

    /** @return array{daily: int, monthly: int, contacts: int, failed_today: int} */
    public static function usage(string $provider): array
    {
        $today = now()->toDateString();
        $month = DB::table('email_provider_usage')->where('provider', $provider)
            ->whereBetween('date', [now()->startOfMonth()->toDateString(), $today]);
        $day = DB::table('email_provider_usage')->where('provider', $provider)->where('date', $today)->first(['sent', 'failed']);

        return [
            'daily' => (int) ($day->sent ?? 0),
            'monthly' => (int) $month->sum('sent'),
            'contacts' => DB::table('email_provider_contacts')->where('provider', $provider)->count(),
            'failed_today' => (int) ($day->failed ?? 0),
        ];
    }

    /** Why a provider cannot take this message now (null = it can). */
    public static function blocker(array $provider, array $recipients): ?string
    {
        if (Cache::has(self::pauseKey($provider['key']))) {
            return 'quota_error';
        }
        $usage = self::usage($provider['key']);
        $count = max(1, count($recipients));
        if ($provider['daily'] && $provider['daily'] < $usage['daily'] + $count) {
            return 'daily_limit';
        }
        if ($provider['monthly'] && $provider['monthly'] < $usage['monthly'] + $count) {
            return 'monthly_limit';
        }
        if ($provider['contacts']) {
            // No recipients (dashboard status): could it take one more new contact?
            $new = $recipients === [] ? 1 : count($recipients)
                - DB::table('email_provider_contacts')->where('provider', $provider['key'])->whereIn('email_hash', array_map(self::hash(...), $recipients))->count();
            if ($provider['contacts'] < $usage['contacts'] + $new) {
                return 'contact_limit';
            }
        }

        return null;
    }

    /** Status for the dashboard: active, limit reached, paused after a quota error, off or not set up. */
    public static function status(array $provider): string
    {
        if (! $provider['enabled']) {
            return 'off';
        }
        if (! $provider['configured']) {
            return 'no_key';
        }

        return match (self::blocker($provider, [])) {
            null => 'active',
            'quota_error' => 'paused',
            default => 'limit',
        };
    }

    public static function recordSent(string $provider, array $recipients): void
    {
        self::bump($provider, 'sent', max(1, count($recipients)));
        $now = now();
        DB::table('email_provider_contacts')->insertOrIgnore(array_map(fn ($email) => [
            'provider' => $provider, 'email_hash' => self::hash($email), 'created_at' => $now,
        ], $recipients));
    }

    public static function recordFailure(string $provider): void
    {
        self::bump($provider, 'failed', 1);
    }

    /** A quota / limit answer from the provider: skip it until its day resets. */
    public static function pause(string $provider): void
    {
        Cache::put(self::pauseKey($provider), true, Carbon::tomorrow());
    }

    public static function looksLikeQuotaError(string $message): bool
    {
        return (bool) preg_match('/HTTP (402|429)\b|quota|limit (reached|exceeded)|too many requests|credits?|exceeded/i', $message);
    }

    public static function slotLabel(int $priority): string
    {
        return __(self::SLOTS[$priority] ?? $priority.'th');
    }

    protected static function bump(string $provider, string $column, int $by): void
    {
        $today = now()->toDateString();
        DB::table('email_provider_usage')->insertOrIgnore(['provider' => $provider, 'date' => $today, 'sent' => 0, 'failed' => 0]);
        DB::table('email_provider_usage')->where('provider', $provider)->where('date', $today)->increment($column, $by);
    }

    protected static function pauseKey(string $provider): string
    {
        return 'mail-provider-paused:'.$provider.':'.now()->toDateString();
    }

    public static function hash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }
}
