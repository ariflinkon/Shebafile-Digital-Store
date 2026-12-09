<?php

use App\Models\Menu;
use App\Models\Popup;
use App\Services\Checkout\CheckoutFields;
use App\Services\Integrations\WebhookDispatcher;
use App\Services\Security\Captcha;
use App\Support\CurrencyManager;
use App\Support\Settings;
use App\Support\VisitorContext;
use Illuminate\Support\HtmlString;

if (! function_exists('setting')) {
    /** Read a site setting, e.g. setting('auth.google_enabled'). */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('t')) {
    /**
     * Pick the active-language value from a {"bn": "...", "en": "..."} array.
     * Falls back to Bangla, then English, then any non-empty value. Plain strings pass through.
     */
    function t(mixed $value, ?string $locale = null): string
    {
        if ($value === null) {
            return '';
        }
        if (! is_array($value)) {
            return (string) $value;
        }

        $locale ??= app()->getLocale();
        foreach (array_unique([$locale, 'bn', 'en']) as $l) {
            if (isset($value[$l]) && is_string($value[$l]) && trim($value[$l]) !== '') {
                return $value[$l];
            }
        }
        foreach ($value as $v) {
            if (is_string($v) && trim($v) !== '') {
                return $v;
            }
        }

        return '';
    }
}

if (! function_exists('is_bn')) {
    function is_bn(): bool
    {
        return app()->getLocale() === 'bn';
    }
}

if (! function_exists('bn_digits')) {
    /** 2026 → ২০২৬ on the Bangla site (when "Bangla digits" is on). */
    function bn_digits(string|int|float|null $value, bool $force = false): string
    {
        $value = (string) $value;
        if (! $force && (! is_bn() || ! setting('locale.bangla_digits', true))) {
            return $value;
        }

        return strtr($value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
}

if (! function_exists('visitor')) {
    function visitor(): VisitorContext
    {
        return app(VisitorContext::class);
    }
}

if (! function_exists('current_currency')) {
    function current_currency(): string
    {
        return app(CurrencyManager::class)->current();
    }
}

if (! function_exists('money')) {
    /**
     * Show a BDT amount in the visitor's currency: money(1250) → "৳১,২৫০" or "$10.25".
     * Pass $currency to force one; pass $convert=false when $amount is already in $currency.
     */
    function money(float|int|string|null $amount, ?string $currency = null, bool $convert = true): string
    {
        $manager = app(CurrencyManager::class);

        return $convert ? $manager->display($amount, $currency) : $manager->format($amount, $currency);
    }
}

if (! function_exists('localized_url')) {
    /** The current URL in another language (used by the language switcher and hreflang). */
    function localized_url(string $locale): string
    {
        return request()->fullUrlWithQuery(['lang' => $locale]);
    }
}

if (! function_exists('admin_url')) {
    /** URL inside the admin panel, e.g. admin_url('orders/5/edit'). */
    function admin_url(string $path = ''): string
    {
        return url(trim(config('shebafile.admin_path', 'admin'), '/').($path !== '' ? '/'.ltrim($path, '/') : ''));
    }
}

if (! function_exists('feature')) {
    /** Is an optional feature switched on? feature('membership') */
    function feature(string $name): bool
    {
        return (bool) setting('features.'.$name, false);
    }
}

if (! function_exists('webhook')) {
    /** Tell connected tools (n8n, Zapier...) that something happened. $data may be a closure, built only if someone listens. */
    function webhook(string $event, array|Closure $data): void
    {
        app(WebhookDispatcher::class)->dispatch($event, $data);
    }
}

if (! function_exists('popups')) {
    /** Popups, slide-ins and the announcement bar for the current page (see App\Models\Popup::forRequest). */
    function popups(): array
    {
        return Popup::forRequest();
    }
}

if (! function_exists('menu')) {
    /**
     * A storefront menu from Admin → Content → Menus, resolved for the current language:
     * ['title' => 'Company', 'items' => [['label', 'url', 'new_tab', 'icon', 'badge', 'children' => [...]], ...]].
     */
    function menu(string $location): array
    {
        return Menu::for($location);
    }
}

if (! function_exists('captcha')) {
    /** The CAPTCHA widget for a public form (checkout, register, login, support, review); empty when off. */
    function captcha(string $form): HtmlString
    {
        return Captcha::widget($form);
    }
}

if (! function_exists('checkout_fields')) {
    /** Fields the checkout form shows besides name and e-mail, as set in Admin → Settings → Checkout. */
    function checkout_fields(): array
    {
        return CheckoutFields::all();
    }
}
