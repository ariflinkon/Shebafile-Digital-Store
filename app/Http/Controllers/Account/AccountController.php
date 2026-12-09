<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Entitlement;
use App\Models\License;
use App\Models\Order;
use App\Services\Delivery\DeliveryService;
use App\Support\CurrencyManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Customer dashboard: orders, downloads, licenses and profile.
 * Courses, invoices and wishlist are filled in by later phases.
 */
class AccountController extends Controller
{
    public function dashboard(Request $request): View
    {
        $user = $request->user();

        return view('account.dashboard', [
            'user' => $user,
            'stats' => [
                'orders' => Order::query()->ownedBy($user)->paid()->count(),
                'downloads' => Entitlement::query()->ownedBy($user)->count(),
                'licenses' => License::query()->ownedBy($user)->count(),
                'wishlist' => feature('wishlist') ? $user->wishlist()->count() : null,
            ],
            'recentOrders' => Order::query()->ownedBy($user)->with('items:id,order_id,name,quantity')->latest()->limit(5)->get(),
        ]);
    }

    public function orders(Request $request): View
    {
        return view('account.orders', [
            'orders' => Order::query()->ownedBy($request->user())->with('items:id,order_id,name,quantity')
                ->latest()->paginate(15),
        ]);
    }

    public function order(Request $request, Order $order, DeliveryService $delivery): View
    {
        abort_unless(Order::query()->ownedBy($request->user())->whereKey($order->getKey())->exists(), 404);

        return view('account.order', [
            'order' => $order->load(['items', 'notes' => fn ($q) => $q->where('is_customer_visible', true)]),
            'entitlements' => $order->isPaid() ? $delivery->entitlementsFor($order) : collect(),
            'licenses' => $order->licenses()->with('product')->get(),
        ]);
    }

    public function downloads(Request $request): View
    {
        return view('account.downloads', [
            'entitlements' => Entitlement::query()->ownedBy($request->user())
                ->with(['product.activeFiles', 'order:id,number,created_at'])->latest('id')->get(),
        ]);
    }

    public function licenses(Request $request): View
    {
        return view('account.licenses', [
            'licenses' => License::query()->ownedBy($request->user())
                ->with(['product', 'order:id,number'])->withCount('activations')->latest('id')->get(),
        ]);
    }

    public function profile(Request $request, CurrencyManager $currencies): View
    {
        return view('account.profile', [
            'user' => $request->user()->load('socialAccounts'),
            'locales' => config('shebafile.locales'),
            'currencies' => $currencies->all(),
        ]);
    }

    public function updateProfile(Request $request, CurrencyManager $currencies): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9\s\-]{6,20}$/'],
            'locale' => ['nullable', Rule::in(array_keys(config('shebafile.locales')))],
            'currency' => ['nullable', Rule::in($currencies->activeCodes())],
            'email_marketing_consent' => ['nullable', 'boolean'],
            'phone_marketing_consent' => ['nullable', 'boolean'],
        ]);

        $emailConsent = $request->boolean('email_marketing_consent');
        $phoneConsent = $request->boolean('phone_marketing_consent') && filled($data['phone'] ?? null);

        $user->fill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'locale' => $data['locale'] ?? null,
            'currency' => $data['currency'] ?? null,
            'email_marketing_consent' => $emailConsent,
            'phone_marketing_consent' => $phoneConsent,
        ]);
        // Consent timestamps record when the customer said yes (needed for opt-in audits).
        if ($emailConsent && ! $user->getOriginal('email_marketing_consent')) {
            $user->email_marketing_consent_at = now();
        }
        if ($phoneConsent && ! $user->getOriginal('phone_marketing_consent')) {
            $user->phone_marketing_consent_at = now();
        }
        $user->save();

        // The saved preference wins over geo detection from now on.
        $response = redirect()->route('account.profile')->with('status', __('account.profile.saved'));
        foreach (['locale' => 'sf_locale', 'currency' => 'sf_currency'] as $field => $cookie) {
            $response = $user->{$field}
                ? $response->withCookie(cookie($cookie, $user->{$field}, 60 * 24 * 365))
                : $response->withoutCookie($cookie);
        }

        return $response;
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate([
            // Accounts made by Google/Facebook/guest checkout can set a first password without the old one.
            'current_password' => $user->hasPassword() ? ['required', 'current_password:web'] : ['nullable'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user->forceFill(['password' => $request->input('password')])->save();
        activity('auth')->performedOn($user)->causedBy($user)->log('password_changed');

        return redirect()->route('account.profile')->with('status', __('account.profile.password_saved'));
    }
}
