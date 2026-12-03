<?php

namespace App\Services\Auth;

use App\Models\BlocklistEntry;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** Shared sign-in steps for e-mail and social logins on the storefront (web guard). */
class LoginService
{
    /** Translation key explaining why this user may not sign in, or null. */
    public function refusalReason(User $user): ?string
    {
        if (! $user->isActive()) {
            return 'account.suspended';
        }

        if (BlocklistEntry::blocks($user->email, request()->ip())) {
            return 'account.blocked';
        }

        return null;
    }

    public function login(User $user, bool $remember = false, string $method = 'password'): void
    {
        Auth::guard('web')->login($user, $remember);
        request()->session()->regenerate();

        $this->recordLogin($user, $method);
    }

    public function recordLogin(User $user, string $method): void
    {
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->saveQuietly();

        activity('auth')->performedOn($user)->causedBy($user)
            ->withProperties(['method' => $method, 'ip' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 255)])
            ->log('login');
    }
}
