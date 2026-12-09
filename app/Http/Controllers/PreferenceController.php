<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveVisitorContext;
use App\Support\CurrencyManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Manual language / currency switch. The choice is remembered and beats geo detection. */
class PreferenceController extends Controller
{
    public function locale(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, config('shebafile.locales')), 404);
        $request->user()?->forceFill(['locale' => $locale])->saveQuietly();

        return $this->back($request)->withCookie(cookie(ResolveVisitorContext::LOCALE_COOKIE, $locale, 60 * 24 * 365));
    }

    public function currency(Request $request, string $code, CurrencyManager $currencies): RedirectResponse
    {
        $code = strtoupper($code);
        abort_unless(in_array($code, $currencies->activeCodes(), true), 404);
        $request->user()?->forceFill(['currency' => $code])->saveQuietly();

        return $this->back($request)->withCookie(cookie(ResolveVisitorContext::CURRENCY_COOKIE, $code, 60 * 24 * 365));
    }

    protected function back(Request $request): RedirectResponse
    {
        // Only redirect to our own pages.
        $to = (string) $request->query('to', url()->previous('/'));

        $host = parse_url($to, PHP_URL_HOST);
        $isRelative = str_starts_with($to, '/') && ! str_starts_with($to, '//') && ! str_starts_with($to, '/\\');
        $isOwnHost = $host !== null && $host === $request->getHost();

        return $isRelative || $isOwnHost ? redirect()->to($to) : redirect('/');
    }
}
