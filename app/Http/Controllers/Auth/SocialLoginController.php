<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LoginService;
use App\Services\Auth\SocialAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class SocialLoginController extends Controller
{
    public function __construct(protected SocialAuthService $social, protected LoginService $login) {}

    public function redirect(string $provider): SymfonyRedirect
    {
        abort_unless(in_array($provider, $this->social->providers(), true), 404);

        if (! $this->social->isEnabled($provider)) {
            return redirect()->route('login')->withErrors(['email' => __('account.social.disabled', ['provider' => ucfirst($provider)])]);
        }

        return $this->social->driver($provider)->redirect();
    }

    public function callback(string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, $this->social->providers(), true), 404);
        $name = ucfirst($provider);

        if (! $this->social->isEnabled($provider)) {
            return redirect()->route('login')->withErrors(['email' => __('account.social.disabled', ['provider' => $name])]);
        }

        try {
            $profile = $this->social->driver($provider)->user();
        } catch (Throwable $e) {
            Log::warning("Social login failed ({$provider}): ".$e->getMessage());

            return redirect()->route('login')->withErrors(['email' => __('account.social.failed', ['provider' => $name])]);
        }

        $current = auth('web')->user();
        try {
            $user = $this->social->resolveUser($provider, $profile, $current);
        } catch (RuntimeException $e) {
            return $current
                ? redirect()->route('account.dashboard')->withErrors(['email' => __($e->getMessage(), ['provider' => $name])])
                : redirect()->route('login')->withErrors(['email' => __($e->getMessage(), ['provider' => $name])]);
        }
        if ($current) {
            return redirect()->route('account.dashboard')->with('status', __('account.social.linked', ['provider' => $name]));
        }

        if ($error = $this->login->refusalReason($user)) {
            return redirect()->route('login')->withErrors(['email' => __($error)]);
        }

        $this->login->login($user, remember: true, method: $provider);

        return redirect()->intended(route('account.dashboard'));
    }
}
