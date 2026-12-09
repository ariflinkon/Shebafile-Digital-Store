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

    /**
     * SMS / WhatsApp: our own links become short tracked ones (shebafile.com/m/l/{token}/{n}), which are also shorter
     * than the UTM-tagged originals, so clicks show in the channel report.
     */
    public static function shortenTextLinks(string $text, MarketingMessage $message): string
    {
        $links = [];
        $text = (string) preg_replace_callback('~https?://[^\s<>"]+~u', function ($m) use (&$links, $message) {
            $url = rtrim($m[0], '.,;:!?)');
            $tail = substr($m[0], strlen($url));
            if (! self::isOurs($url) || str_contains($url, '/unsubscribe/') || count($links) >= 9) {
                return $m[0];
            }
            $links[] = $url;

            return route('marketing.link', ['token' => $message->token, 'n' => count($links)]).$tail;
        }, $text);

        if ($links) {
            $message->forceFill(['links' => $links])->saveQuietly();
        }

        return $text;
    }
}
