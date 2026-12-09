<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\BlocklistEntry;
use App\Services\Auth\AccountProvisioner;
use App\Services\Auth\LoginService;
use App\Services\Auth\SocialAuthService;
use App\Services\Security\Captcha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(SocialAuthService $social): View
    {
        return view('auth.register', [
            'socialProviders' => $social->enabledProviders(),
            'registrationEnabled' => (bool) setting('auth.registration_enabled', true),
        ]);
    }

    public function store(Request $request, AccountProvisioner $accounts, LoginService $login): RedirectResponse
    {
        if (! setting('auth.registration_enabled', true)) {
            throw ValidationException::withMessages(['email' => __('account.register.disabled')]);
        }

        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'email_marketing_consent' => ['nullable', 'boolean'],
        ]);
        Captcha::verify($request, 'register');

        if (BlocklistEntry::blocks($data['email'], $request->ip())) {
            throw ValidationException::withMessages(['email' => __('account.blocked')]);
        }

        $user = $accounts->createCustomer($data['email'], [
            'name' => $data['name'],
            'password' => $data['password'],
            'email_marketing_consent' => $request->boolean('email_marketing_consent'),
        ], source: 'register');

        $login->login($user, method: 'register');

        return setting('auth.require_email_verification', true)
            ? redirect()->route('verification.notice')
            : redirect()->route('account.dashboard');
    }
}
