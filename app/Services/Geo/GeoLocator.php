<?php

namespace App\Services\Geo;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Finds the visitor's country (ISO-3166 alpha-2) as cheaply as possible:
 *  1. a CDN header (Cloudflare `CF-IPCountry`, or a generic geo header),
 *  2. the country cookie set by an earlier lookup,
 *  3. an IP lookup over HTTP, cached for 30 days per IP with a 2-second timeout.
 * Returns null when the country cannot be found (private IP, lookup failed).
 */
class GeoLocator
{
    public const COOKIE = 'sf_country';

    protected const HEADERS = ['CF-IPCountry', 'X-Country-Code', 'X-Geo-Country', 'CloudFront-Viewer-Country'];

    public function countryFor(Request $request): ?string
    {
        foreach (self::HEADERS as $header) {
            if ($code = $this->normalize($request->header($header))) {
                return $code;
            }
        }

        if ($code = $this->normalize($request->cookie(self::COOKIE))) {
            return $code;
        }

        if (! setting('locale.geo_detect', true)) {
            return null;
        }

        return $this->lookup((string) $request->ip());
    }

    public function lookup(string $ip): ?string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $code = Cache::remember('geo:'.sha1($ip), now()->addDays(30), function () use ($ip) {
            try {
                $url = strtr((string) setting('locale.geo_provider'), [
                    '{ip}' => $ip,
                    '{key}' => (string) setting('locale.geo_api_key', ''),
                ]);
                $json = Http::timeout(2)->connectTimeout(1)->acceptJson()->get($url)->json();
                $value = $json['country_code'] ?? $json['countryCode'] ?? $json['country'] ?? null;

                return $this->normalize(is_string($value) ? $value : null) ?? '';
            } catch (Throwable) {
                return '';
            }
        });

        return $code ?: null;
    }

    protected function normalize(?string $value): ?string
    {
        $value = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z]{2}$/', $value) && ! in_array($value, ['XX', 'T1'], true) ? $value : null;
    }
}
