<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\Auth\OrderCredentials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * "Set your password" for the account an order made (link on the thank-you page and in the order e-mail). No reset
 * e-mail round trip: the signed link is the proof. Saving signs the customer in and opens their downloads.
 */
class SetPasswordController extends Controller
{
    public function __construct(protected OrderCredentials $credentials) {}

    public function show(Request $request, Order $order): View|RedirectResponse
    {
        if (! $this->credentials->canSetPassword($order, $request->boolean('m'))) {
            return $this->done($order);
        }

        return view('auth.set-password', ['order' => $order, 'email' => $order->user->email, 'action' => $request->fullUrl()]);
    }

    public function store(Request $request, Order $order, LoginService $login): RedirectResponse
    {
        $viaMail = $request->boolean('m');
        if (! $this->credentials->canSetPassword($order, $viaMail)) {
            return $this->done($order);
        }
        $request->validate(['password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()]]);

        /** @var User $user */
        $user = $order->user;
        $user->forceFill([
            'password' => $request->input('password'),
            'must_set_password' => false,
            'remember_token' => Str::random(60),
            // A link that came by e-mail proves the address.
            'email_verified_at' => $viaMail ? ($user->email_verified_at ?? now()) : $user->email_verified_at,
        ])->save();
        $this->credentials->forget($user);
        activity('auth')->performedOn($user)->causedBy($user)->withProperties(['order' => $order->number])->log('password_set');

        if ($reason = $login->refusalReason($user)) {
            return redirect()->route('login')->withErrors(['email' => __($reason)]);
        }
        $login->login($user, remember: true, method: 'set_password');

        return redirect()->route('account.downloads')->with('status', __('account.set_password.done'));
    }

    /** Already set (or not this order's account): sign in normally, or go to the account when signed in. */
    protected function done(Order $order): RedirectResponse
    {
        return auth('web')->check()
            ? redirect()->route('account.dashboard')
            : redirect()->route('login')->with('status', __('account.set_password.already'));
    }
}
