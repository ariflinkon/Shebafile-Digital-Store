<?php

namespace App\Marketing;

use App\Models\MarketingMessage;

/** UTM tags on our own links, and click tracking for e-mails. */
class Links
{
    public static function utm(string $url, string $medium, ?string $campaign): string
    {
        if (! self::isOurs($url) || str_contains($url, 'utm_source=')) {
            return $url;
        }
        $params = http_build_query(array_filter([
            'utm_source' => setting('marketing.utm_source', 'shebafile'),
            'utm_medium' => $medium,
            'utm_campaign' => $campaign,
        ]));
        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        return $base.(str_contains($base, '?') ? '&' : '?').$params.($fragment !== null ? '#'.$fragment : '');
    }

    public static function isOurs(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return $host === null || $host === parse_url(config('app.url'), PHP_URL_HOST) || $host === request()?->getHost();
    }

    /** Every link in the e-mail goes through /m/c/{token} (signed, so it cannot be used as an open redirect). */
    public static function trackClicks(string $html, MarketingMessage $message): string
    {
        return (string) preg_replace_callback('/href="([^"]+)"/i', function ($m) use ($message) {
            $url = html_entity_decode($m[1]);
            if (! preg_match('~^https?://~i', $url) || str_contains($url, '/unsubscribe/')) {
                return $m[0];
            }

            return 'href="'.e(self::clickUrl($message, $url)).'"';
        }, $html);
    }

    public static function clickUrl(MarketingMessage $message, string $url): string
    {
        return route('marketing.click', ['token' => $message->token, 'u' => $url, 's' => self::signature($message->token, $url)]);
    }

    public static function signature(string $token, string $url): string
    {
        return substr(hash_hmac('sha256', $token.'|'.$url, (string) config('app.key')), 0, 20);
    }
}
