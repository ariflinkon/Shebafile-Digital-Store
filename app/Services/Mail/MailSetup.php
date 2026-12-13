<?php

namespace App\Services\Mail;

use App\Mail\Transports\PhpMailTransport;
use App\Mail\Transports\ProviderChainTransport;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Where the store's e-mail goes out (Admin → Settings → E-mail):
 *  - smtp: your own mailbox on the website's server (Hostinger e-mail), like WordPress's WP Mail SMTP: best inbox rate;
 *  - php: PHP mail(), what WordPress does by default, sent by the website's server;
 *  - providers: e-mail APIs (Brevo, Sender.net, Mailjet, Mailtrap, Resend) in the admin's priority order, with
 *    daily / monthly / contact limits and automatic failover to the next one (see EmailProviders);
 *  - env: whatever the .env file says.
 * Marketing e-mail can use another driver than order e-mail (e.g. campaigns through Brevo).
 * Also checks the DNS records (SPF, DKIM, DMARC) that keep e-mail out of spam.
 */
class MailSetup
{
    public const DRIVERS = ['smtp', 'php', 'providers', 'env'];

    /** SPF include and DKIM selectors per sending service. */
    public const PROVIDERS = [
        'hostinger' => ['spf' => '_spf.mail.hostinger.com', 'dkim' => ['hostingermail1', 'hostingermail2', 'hostingermail3']],
        'brevo' => ['spf' => 'spf.brevo.com', 'dkim' => ['brevo1', 'brevo2', 'mail']],
        'mailjet' => ['spf' => 'spf.mailjet.com', 'dkim' => ['mailjet']],
        'sender' => ['spf' => null, 'dkim' => ['sender', 'sndr']],
        'mailtrap' => ['spf' => null, 'dkim' => ['rwmt1', 'rwmt2']],
        'resend' => ['spf' => null, 'dkim' => ['resend']],
    ];

    /** Custom transports, registered once at boot (cheap: nothing is read until mail is sent). */
    public static function register(MailManager $mail): void
    {
        $mail->extend('providers', fn () => new ProviderChainTransport);
        $mail->extend('phpmail', fn () => new PhpMailTransport);
    }

    public static function driver(): string
    {
        $driver = self::normalize(setting('mail.driver') ?: (setting('mail.override') ? 'smtp' : 'env'));

        return in_array($driver, self::DRIVERS, true) ? $driver : 'env';
    }

    /** Old single-API choices (Brevo, SendLayer) now mean the provider chain. */
    public static function normalize(mixed $driver): string
    {
        return in_array($driver, ['brevo', 'sendlayer'], true) ? 'providers' : (string) $driver;
    }

    /** Laravel mailer name for a driver. */
    public static function mailerFor(string $driver): string
    {
        return match ($driver) {
            'smtp' => 'smtp', 'php' => 'phpmail', 'providers' => 'providers',
            default => (string) (self::$envDefault ?? config('mail.default')),
        };
    }

    /** Mailer named in .env, before the admin's choice replaced it. */
    protected static ?string $envDefault = null;

    /**
     * The mailer marketing e-mail uses. "Same as order e-mail" is worked out from the admin setting itself: reading
     * config('mail.default') here was wrong whenever the mail manager had not been created yet in the request (it is
     * what applies the admin's choice), so test sends and automations went to the .env mailer and failed.
     */
    public static function marketingMailer(): string
    {
        self::apply();
        $driver = self::normalize(setting('mail.marketing_driver', 'same'));
        if (! in_array($driver, self::DRIVERS, true)) {
            $driver = self::driver(); // "same" (or an old value): the order e-mail driver
        }

        return $driver === 'env' ? (string) (self::$envDefault ?? config('mail.default')) : self::mailerFor($driver);
    }

    /** Point Laravel's mail config at the admin's choice. Runs when mail is first used in a request. */
    public static function apply(): void
    {
        try {
            self::$envDefault ??= (string) config('mail.default');
            $driver = self::driver();
            config([
                'mail.mailers.providers' => ['transport' => 'providers'],
                'mail.mailers.phpmail' => ['transport' => 'phpmail'],
            ]);
            $usesSmtp = $driver === 'smtp' || setting('mail.marketing_driver') === 'smtp';
            if ($usesSmtp && filled(setting('mail.host'))) {
                config([
                    'mail.mailers.smtp.scheme' => setting('mail.scheme') ?: ((int) setting('mail.port') === 465 ? 'smtps' : 'smtp'),
                    'mail.mailers.smtp.host' => trim((string) setting('mail.host')),
                    'mail.mailers.smtp.port' => (int) setting('mail.port', 465),
                    'mail.mailers.smtp.username' => setting('mail.username'),
                    'mail.mailers.smtp.password' => setting('mail.password'),
                    'mail.mailers.smtp.timeout' => 20,
                    'mail.mailers.smtp.local_domain' => self::domain() ?: null,
                ]);
            }
            if ($driver !== 'env') {
                config(['mail.default' => self::mailerFor($driver)]);
                if ($from = trim((string) setting('mail.from_address'))) {
                    config(['mail.from.address' => $from]);
                }
                if ($name = t(setting('mail.from_name'))) {
                    config(['mail.from.name' => $name]);
                }
            }
            if ($reply = trim((string) setting('mail.reply_to'))) {
                config(['mail.reply_to' => ['address' => $reply, 'name' => config('mail.from.name')]]);
            }
        } catch (Throwable) {
            // No settings table yet (fresh install): keep .env values.
        }
    }

    /** After saving: mail sent later in this request uses the new values. */
    public static function refresh(): void
    {
        self::apply();
        foreach (['smtp', 'phpmail', 'providers'] as $name) {
            app('mail.manager')->purge($name);
        }
    }

    /** The domain e-mails are sent from (the part after @ in the From address). */
    public static function domain(): string
    {
        $from = (string) (setting('mail.from_address') ?: setting('mail.username') ?: config('mail.from.address'));

        return strtolower(trim(str_contains($from, '@') ? substr($from, strrpos($from, '@') + 1) : (parse_url((string) config('app.url'), PHP_URL_HOST) ?: '')));
    }

    // ------------------------------------------------------------------ spam check (DNS)

    /** @var callable(string, int): array */
    protected $lookup;

    public function __construct(?callable $lookup = null)
    {
        $this->lookup = $lookup ?? fn (string $name, int $type) => @dns_get_record($name, $type) ?: [];
    }

    /**
     * The checks that decide whether mail lands in the inbox, with the exact record to add when one is missing.
     *
     * @return list<array{key: string, label: string, ok: bool, warn: bool, found: ?string, add: ?array, note: string}>
     */
    public function check(?string $domain = null, bool $fresh = false): array
    {
        $domain = $domain ?: self::domain();
        if ($domain === '') {
            return [];
        }
        $key = 'mail-dns:'.$domain.':'.self::driver().':'.setting('mail.marketing_driver').':'.implode(',', array_keys(EmailProviders::chain()));
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addMinutes(10), fn () => $this->run($domain));
    }

    /** The services that send for the domain (from both drivers), so SPF / DKIM advice fits. */
    protected function providers(string $domain): array
    {
        $out = [];
        foreach ([self::driver(), self::normalize(setting('mail.marketing_driver'))] as $driver) {
            if ($driver === 'providers') {
                array_push($out, ...array_keys(EmailProviders::chain()));

                continue;
            }
            $out[] = match ($driver) {
                'smtp', 'php' => str_contains(strtolower((string) setting('mail.host')), 'hostinger') || $this->mxHas($domain, 'hostinger') ? 'hostinger' : 'own',
                default => null,
            };
        }

        return array_values(array_unique(array_filter($out)));
    }

    protected function run(string $domain): array
    {
        $providers = $this->providers($domain);
        $hostinger = in_array('hostinger', $providers, true);
        $includes = array_values(array_filter(array_map(fn ($p) => self::PROVIDERS[$p]['spf'] ?? null, $providers)));
        $rows = [];

        // MX: where replies and bounces go.
        $mx = array_map(fn ($r) => strtolower($r['target'] ?? ''), $this->dns($domain, DNS_MX));
        $rows[] = ['key' => 'mx', 'label' => 'MX', 'ok' => (bool) $mx, 'warn' => false, 'found' => implode(', ', $mx) ?: null,
            'add' => $mx ? null : ['MX', '@', $hostinger ? 'mx1.hostinger.com (priority 5) and mx2.hostinger.com (priority 10)' : "Your mailbox provider's MX records"],
            'note' => 'Without MX records replies and bounces are lost, and many inboxes distrust the domain.'];

        // SPF: which servers may send for the domain. Exactly one record, including every sending service.
        $spf = array_values(array_filter(array_map(fn ($r) => $r['txt'] ?? '', $this->dns($domain, DNS_TXT)), fn ($t) => str_starts_with(strtolower($t), 'v=spf1')));
        $missing = array_values(array_filter($includes, fn ($inc) => ! array_filter($spf, fn ($t) => str_contains(strtolower($t), 'include:'.$inc))));
        $ok = count($spf) === 1 && ! $missing && ($includes || in_array('own', $providers, true) || $providers === []);
        $suggest = 'v=spf1 a mx'.implode('', array_map(fn ($i) => ' include:'.$i, $includes)).' ~all';
        if (count($spf) === 1 && $missing) {
            $suggest = preg_replace('/\s+([~\-?+]all)\s*$/i', implode('', array_map(fn ($i) => ' include:'.$i, $missing)).' $1', $spf[0]) ?: $suggest;
        }
        $rows[] = ['key' => 'spf', 'label' => 'SPF', 'ok' => $ok, 'warn' => count($spf) > 1, 'found' => implode(' | ', $spf) ?: null,
            'add' => $ok ? null : ['TXT', '@', $suggest],
            'note' => count($spf) > 1 ? 'There is more than one SPF record. Keep only one: merge them into the record shown.'
                : 'Tells inboxes which servers may send for '.$domain.'.'.(array_intersect(['sender', 'mailtrap', 'resend'], $providers) ? ' Sender.net, Mailtrap and Resend use their own return-path subdomain: add the records each one shows for your domain.' : '')];

        // DKIM: a signature on every e-mail.
        $selectors = array_values(array_unique(array_filter([trim((string) setting('mail.dkim_selector', '')),
            ...array_merge(...array_map(fn ($p) => self::PROVIDERS[$p]['dkim'] ?? [], $providers ?: ['own'])), 'default', 'mail', 'dkim'])));
        $found = null;
        foreach ($selectors as $sel) {
            $name = $sel.'._domainkey.'.$domain;
            $txt = implode('', array_map(fn ($r) => $r['txt'] ?? '', $this->dns($name, DNS_TXT)));
            $cname = $this->dns($name, DNS_CNAME)[0]['target'] ?? null;
            if (str_contains(strtolower($txt), 'p=') || $cname) {
                $found = $sel.': '.($cname ? 'CNAME → '.$cname : 'key found');
                break;
            }
        }
        $where = match (true) {
            in_array('brevo', $providers, true) => 'Brevo → Senders, domains & dedicated IPs → Domains → Authenticate',
            in_array('mailjet', $providers, true) => 'Mailjet → Account settings → Domains & senders',
            in_array('resend', $providers, true) => 'Resend → Domains',
            in_array('mailtrap', $providers, true) => 'Mailtrap → Sending Domains',
            in_array('sender', $providers, true) => 'Sender.net → Settings → Domains',
            $hostinger => 'hPanel → Emails → '.$domain.' → DNS settings / Authenticate domain',
            default => 'your e-mail provider',
        };
        $rows[] = ['key' => 'dkim', 'label' => 'DKIM', 'ok' => (bool) $found, 'warn' => false, 'found' => $found,
            'add' => $found ? null : ['TXT / CNAME', 'selector._domainkey', 'Copy the DKIM record(s) from '.$where.'. If the selector is unusual, type it below.'],
            'note' => 'Signs each e-mail so inboxes know it really comes from '.$domain.' and was not changed.'];

        // DMARC: what inboxes do when SPF or DKIM fail.
        $dmarc = array_values(array_filter(array_map(fn ($r) => $r['txt'] ?? '', $this->dns('_dmarc.'.$domain, DNS_TXT)), fn ($t) => str_starts_with(strtolower($t), 'v=dmarc1')));
        $none = $dmarc && str_contains(strtolower(str_replace(' ', '', $dmarc[0])), 'p=none');
        $rows[] = ['key' => 'dmarc', 'label' => 'DMARC', 'ok' => (bool) $dmarc, 'warn' => $none, 'found' => $dmarc[0] ?? null,
            'add' => $dmarc ? null : ['TXT', '_dmarc', 'v=DMARC1; p=quarantine; adkim=r; aspf=r; rua=mailto:postmaster@'.$domain],
            'note' => $none ? 'Works, but p=none only watches. Once SPF and DKIM pass for a couple of weeks, change it to p=quarantine.'
                : 'Gmail and Yahoo require DMARC from bulk senders. Without it more mail goes to spam.'];

        // From address: must be on the checked domain; with SMTP it should be the mailbox that logs in (or its alias).
        $user = strtolower(trim((string) setting('mail.username', '')));
        $from = strtolower(trim((string) (setting('mail.from_address') ?: $user)));
        if (self::driver() === 'smtp' && $user !== '') {
            $same = $from === $user;
            $rows[] = ['key' => 'from', 'label' => 'From address', 'ok' => $same, 'warn' => ! $same && str_ends_with($from, '@'.$domain), 'found' => $from, 'add' => null,
                'note' => $same ? 'Sent from the same mailbox that logs in, so SPF and DKIM line up.'
                    : 'Different from the login mailbox ('.$user.'). Make it an alias of that mailbox, or use the mailbox itself.'];
        }

        return $rows;
    }

    protected function mxHas(string $domain, string $needle): bool
    {
        foreach ($this->dns($domain, DNS_MX) as $r) {
            if (str_contains(strtolower($r['target'] ?? ''), $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function dns(string $name, int $type): array
    {
        try {
            return (array) ($this->lookup)($name, $type);
        } catch (Throwable) {
            return [];
        }
    }
}
