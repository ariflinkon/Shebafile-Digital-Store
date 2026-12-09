<?php

namespace App\Services\Tracking;

use App\Http\Middleware\CaptureAttribution;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Who an event belongs to, for server-side events: browser ids (fbp, fbc, GA client id,
 * TikTok ttp/ttclid), IP, user agent and contact details. Each platform hashes what it needs.
 */
class Identity
{
    public const CONSENT_COOKIE = 'sf_consent';

    /** Third-party cookies set by the pixels: never encrypted by Laravel. */
    public const COOKIES = ['_fbp', '_fbc', '_ga', '_ttp', '_scid', '_epik', self::CONSENT_COOKIE];

    public static function fromRequest(Request $request, ?User $user = null): array
    {
        $user ??= $request->user('web');
        $attribution = CaptureAttribution::read($request) ?? [];
        $fbclid = $request->query('fbclid') ?: ($attribution['fbclid'] ?? null);

        return array_filter([
            'fbp' => self::cookie($request, '_fbp'),
            'fbc' => self::cookie($request, '_fbc') ?: ($fbclid ? 'fb.1.'.((int) (microtime(true) * 1000)).'.'.$fbclid : null),
            'ga_client_id' => self::gaClientId(self::cookie($request, '_ga')),
            'ttp' => self::cookie($request, '_ttp'),
            'ttclid' => $request->query('ttclid') ?: ($attribution['ttclid'] ?? null),
            'scid' => self::cookie($request, '_scid'),
            'sccid' => $request->query('ScCid') ?: ($attribution['ScCid'] ?? null),
            'epik' => self::cookie($request, '_epik') ?: ($request->query('epik') ?: ($attribution['epik'] ?? null)),
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'url' => $request->fullUrl(),
            'referrer' => $request->headers->get('referer'),
            'email' => $user?->email,
            'phone' => $user?->phone,
            'name' => $user?->name,
            'external_id' => $user ? (string) $user->getKey() : null,
            'country' => visitor()->country,
            'consent' => self::consentGiven($request),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** For events that happen later (payment confirmed by the gateway): what we saw at checkout. */
    public static function fromOrder(Order $order): array
    {
        $seen = (array) ($order->meta['tracking'] ?? []);

        return array_filter([
            ...$seen,
            'ip' => $seen['ip'] ?? $order->ip_address,
            'user_agent' => $seen['user_agent'] ?? $order->user_agent,
            'email' => $order->customer_email,
            'phone' => $order->customer_phone,
            'name' => $order->customer_name,
            'external_id' => $order->user_id ? (string) $order->user_id : ($seen['external_id'] ?? null),
            'country' => $order->billing['country'] ?? ($seen['country'] ?? null),
            'url' => $seen['url'] ?? route('checkout'),
            'consent' => $seen['consent'] ?? ! setting('tracking.consent_required', false),
        ], fn ($v) => $v !== null && $v !== '');
    }

    public static function consentGiven(Request $request): bool
    {
        return ! setting('tracking.consent_required', false) || $request->cookies->get(self::CONSENT_COOKIE) === 'granted';
    }

    protected static function cookie(Request $request, string $name): ?string
    {
        $value = $request->cookies->get($name);

        return is_string($value) && $value !== '' ? mb_substr($value, 0, 255) : null;
    }

    /** "_ga" cookie "GA1.1.123456789.1700000000" → client id "123456789.1700000000". */
    public static function gaClientId(?string $cookie): ?string
    {
        return $cookie && preg_match('/^GA\d\.\d+\.(\d+\.\d+)$/', $cookie, $m) ? $m[1] : null;
    }

    public static function hash(?string $value): ?string
    {
        $value = $value === null ? '' : mb_strtolower(trim($value));

        return $value === '' ? null : hash('sha256', $value);
    }

    /** E.164 digits for hashing: +8801712345678 → 8801712345678. */
    public static function phoneDigits(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return $digits === '' ? null : $digits;
    }
}
