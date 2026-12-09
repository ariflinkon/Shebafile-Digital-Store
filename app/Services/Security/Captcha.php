<?php

namespace App\Services\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Cloudflare Turnstile on public forms (free, no puzzles for real people). Turned on per form in
 * Admin → Settings → Security. Forms: checkout, register, login, support, review.
 */
class Captcha
{
    public const FORMS = ['checkout', 'register', 'login', 'support', 'review'];

    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function enabled(string $form): bool
    {
        return (bool) setting('security.captcha_enabled')
            && filled(setting('security.turnstile_site_key'))
            && filled(setting('security.turnstile_secret'))
            && in_array($form, (array) setting('security.captcha_forms', self::FORMS), true);
    }

    /** The widget for a form; empty when CAPTCHA is off for it. Put it inside the <form>. */
    public static function widget(string $form): HtmlString
    {
        if (! static::enabled($form)) {
            return new HtmlString('');
        }

        return new HtmlString(sprintf(
            '<div class="cf-turnstile" data-sitekey="%s" data-action="%s" data-language="%s" data-theme="auto"></div>'
            .'<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>',
            e(setting('security.turnstile_site_key')), e($form), e(app()->getLocale()),
        ));
    }

    /** Throws a validation error on the "captcha" field when the check fails. */
    public static function verify(Request $request, string $form): void
    {
        if (! static::enabled($form)) {
            return;
        }

        $token = (string) $request->input('cf-turnstile-response');
        $ok = false;
        if ($token !== '') {
            try {
                $ok = (bool) Http::asForm()->timeout(8)->post(self::VERIFY_URL, [
                    'secret' => setting('security.turnstile_secret'),
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ])->json('success');
            } catch (\Throwable $e) {
                report($e);
                $ok = true; // Cloudflare down: let the customer through rather than lose the sale.
            }
        }

        if (! $ok) {
            throw ValidationException::withMessages(['captcha' => __('Please confirm you are not a robot and try again.')]);
        }
    }
}
