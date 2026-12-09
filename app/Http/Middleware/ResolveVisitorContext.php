<?php

namespace App\Http\Middleware;

use App\Services\Geo\GeoLocator;
use App\Support\CurrencyManager;
use App\Support\VisitorContext;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language and display currency for each storefront request.
 *
 * Priority (highest first), separately for language and currency:
 *  1. explicit switch: ?lang=bn|en / ?currency=USD (remembered in a cookie)
 *  2. the remembered cookie (a manual choice made earlier)
 *  3. the signed-in customer's saved preference
 *  4. the visitor's country: Bangladesh → Bangla + BDT, elsewhere → English + USD
 *     (rules editable in Admin → Settings → Language & currency)
 *  5. the site default
 *
 * Search engine bots skip geo detection and get the default language, so both
 * language versions stay crawlable through ?lang= and hreflang links.
 */
class ResolveVisitorContext
{
    public const LOCALE_COOKIE = 'sf_locale';

    public const CURRENCY_COOKIE = 'sf_currency';

    public function __construct(
        protected GeoLocator $geo,
        protected CurrencyManager $currencies,
        protected VisitorContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locales = array_keys(config('shebafile.locales'));
        $ctx = $this->context;
        $ctx->isBot = (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|lighthouse|headless|preview/i', (string) $request->userAgent());

        $user = $request->user();
        $queue = [];

        // Country (only looked up when something below needs it)
        $country = null;
        $countryResolved = false;
        $resolveCountry = function () use (&$country, &$countryResolved, $request, $ctx) {
            if (! $countryResolved) {
                $countryResolved = true;
                $country = $ctx->isBot ? null : $this->geo->countryFor($request);
                if ($country && $request->cookie(GeoLocator::COOKIE) !== $country) {
                    Cookie::queue(GeoLocator::COOKIE, $country, 60 * 24 * 30);
                }
            }

            return $country;
        };

        // Language
        $locale = null;
        if (in_array($q = $request->query('lang'), $locales, true)) {
            [$locale, $ctx->localeSource] = [$q, 'query'];
            $queue[self::LOCALE_COOKIE] = $q;
        } elseif (in_array($c = $request->cookie(self::LOCALE_COOKIE), $locales, true)) {
            [$locale, $ctx->localeSource] = [$c, 'cookie'];
        } elseif ($user && in_array($user->locale, $locales, true)) {
            [$locale, $ctx->localeSource] = [$user->locale, 'user'];
        } elseif (! $ctx->isBot && setting('locale.geo_detect', true) && ($rule = $this->ruleFor($resolveCountry()))) {
            [$locale, $ctx->localeSource] = [$rule['locale'], 'geo'];
        }
        $locale = in_array($locale, $locales, true) ? $locale : setting('locale.default', 'bn');

        // Currency
        $currency = null;
        $active = $this->currencies->activeCodes();
        if (setting('features.multi_currency', true)) {
            if (in_array($q = strtoupper((string) $request->query('currency')), $active, true)) {
                [$currency, $ctx->currencySource] = [$q, 'query'];
                $queue[self::CURRENCY_COOKIE] = $q;
            } elseif (in_array($c = strtoupper((string) $request->cookie(self::CURRENCY_COOKIE)), $active, true)) {
                [$currency, $ctx->currencySource] = [$c, 'cookie'];
            } elseif ($user && in_array($user->currency, $active, true)) {
                [$currency, $ctx->currencySource] = [$user->currency, 'user'];
            } elseif (! $ctx->isBot && setting('locale.geo_detect', true) && ($rule = $this->ruleFor($resolveCountry()))) {
                [$currency, $ctx->currencySource] = [$rule['currency'], 'geo'];
            }
        }
        $currency = in_array($currency, $active, true) ? $currency : $this->currencies->baseCode();

        $ctx->country = $countryResolved ? $country : null;
        $ctx->locale = $locale;
        $ctx->currency = $currency;

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        $response = $next($request);

        foreach ($queue as $name => $value) {
            $response->headers->setCookie(Cookie::make($name, $value, 60 * 24 * 365));
        }

        // Language/currency differ per visitor: tell shared caches not to mix them up.
        $response->headers->set('Vary', trim($response->headers->get('Vary').', Cookie', ', '));

        return $response;
    }

    /** @return array{locale: string, currency: string}|null */
    protected function ruleFor(?string $country): ?array
    {
        if (! $country) {
            return null;
        }

        $rules = (array) setting('locale.country_rules', []);
        if (isset($rules[$country]['locale'], $rules[$country]['currency'])) {
            return $rules[$country];
        }

        return [
            'locale' => setting('locale.international_locale', 'en'),
            'currency' => setting('locale.international_currency', 'USD'),
        ];
    }
}
