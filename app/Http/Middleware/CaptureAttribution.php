<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers where a visitor came from (UTM tags, Facebook/Google/TikTok click ids,
 * referrer, landing page) in a cookie, so the order records its source.
 * A new campaign visit (UTM tags / click id) replaces the stored source; plain referrals
 * and direct visits only fill an empty one.
 */
class CaptureAttribution
{
    public const COOKIE = 'sf_attr';

    protected const PARAMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid', 'gclid', 'ttclid', 'ScCid', 'epik'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || $request->ajax() || $request->is(config('shebafile.admin_path', 'admin').'*', 'livewire*', 'payment/*')) {
            return $response;
        }

        $params = array_filter($request->only(self::PARAMS), fn ($v) => is_string($v) && $v !== '');
        $referrer = (string) $request->headers->get('referer');
        $external = $referrer !== '' && parse_url($referrer, PHP_URL_HOST) !== $request->getHost();
        $hasCookie = $request->cookies->has(self::COOKIE);

        if (! $params && $hasCookie) {
            return $response; // keep the earlier campaign/referrer
        }
        if (! $params && ! $external && ! $hasCookie) {
            $data = ['source_type' => 'typein'];
        } else {
            $data = array_map(fn ($v) => Str::limit($v, 255, ''), $params);
            $data['source_type'] = $params ? 'utm' : 'referral';
            if ($external) {
                $data['referrer'] = Str::limit($referrer, 500, '');
            }
        }
        $data['landing_page'] = Str::limit($request->url(), 500, '');
        $data['at'] = now()->toIso8601String();

        return tap($response, fn (Response $r) => $r->headers->setCookie(
            cookie(self::COOKIE, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 60 * 24 * 30)
        ));
    }

    /** Attribution for an order being placed now. */
    public static function read(Request $request): ?array
    {
        $data = json_decode((string) $request->cookie(self::COOKIE), true);

        return is_array($data) ? array_filter($data, fn ($v) => is_string($v) && $v !== '') : null;
    }
}
