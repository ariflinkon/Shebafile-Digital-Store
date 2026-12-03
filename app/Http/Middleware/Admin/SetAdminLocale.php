<?php

namespace App\Http\Middleware\Admin;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin panel language: the staff member's own choice (separate from their storefront language), else Settings → Language → admin default. */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = array_keys(config('shebafile.locales'));
        $user = auth('admin')->user();

        $locale = $user?->admin_locale;
        if (! in_array($locale, $locales, true)) {
            $locale = setting('locale.admin_locale', 'en');
        }
        if (! in_array($locale, $locales, true)) {
            $locale = 'en';
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
