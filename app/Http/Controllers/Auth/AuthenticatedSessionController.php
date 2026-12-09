<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AccountProvisioner;
use App\Services\Auth\LoginService;
use App\Services\Auth\SocialAuthService;
use App\Services\Security\Captcha;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(protected LoginService $login, protected AccountProvisioner $accounts) {}

    public function create(SocialAuthService $social): View
    {
        return view('auth.login', ['socialProviders' => $social->enabledProviders()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        Captcha::verify($request, 'login');

        $throttleKey = Str::transliterate(Str::lower($data['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        /** @var User|null $user */
        $user = $this->accounts->findByEmail($data['email']);

        if (! $user || ! $user->hasPassword() || ! Hash::check($data['password'], $user->getAuthPassword())) {
            RateLimiter::hit($throttleKey, 60);
            event(new Failed('web', $user, ['email' => $data['email']]));

            // A passwordless account (Google/Facebook/guest checkout) gets a helpful hint instead of "wrong password".
            $message = $user && ! $user->hasPassword() ? __('account.login.no_password') : __('auth.failed');

            throw ValidationException::withMessages(['email' => $message]);
        }

        if ($reason = $this->login->refusalReason($user)) {
            throw ValidationException::withMessages(['email' => __($reason)]);
        }

        RateLimiter::clear($throttleKey);
        $this->login->login($user, $request->boolean('remember'));

        return redirect()->intended(route('account.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
