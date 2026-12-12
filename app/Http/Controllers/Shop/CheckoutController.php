<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\BlocklistEntry;
use App\Models\GiftCard;
use App\Models\Order;
use App\Payments\PaymentException;
use App\Payments\PaymentManager;
use App\Services\Checkout\Cart;
use App\Services\Checkout\CheckoutFields;
use App\Services\Checkout\CheckoutService;
use App\Services\Checkout\CouponValidator;
use App\Services\Checkout\PaymentService;
use App\Services\Delivery\DeliveryService;
use App\Services\GiftCards\GiftCardService;
use App\Services\Security\Captcha;
use App\Services\Security\FraudGuard;
use App\Services\Tracking\Identity;
use App\Services\Tracking\Tracker;
use App\Support\RecentOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    public function show(Request $request, Cart $cart, CouponValidator $coupons, PaymentManager $gateways): View|RedirectResponse
    {
        if ($cart->isEmpty()) {
            return redirect()->route('cart');
        }
        if (! auth('web')->check() && ! setting('auth.guest_checkout', true)) {
            return redirect()->guest(route('login'));
        }

        $lines = $cart->lines();
        $user = auth('web')->user();
        $offer = $coupons->resolve($cart->couponCode(), $lines, $user?->email, $user?->id);
        $coupon = $offer['coupon'];
        $discount = $offer['discount'];

        // Once per cart, not on every reload of the checkout page.
        $fingerprint = md5($lines->map(fn ($l) => $l->product->id.'x'.$l->quantity)->join(','));
        if ($request->session()->get('tracking.checkout_started') !== $fingerprint) {
            $request->session()->put('tracking.checkout_started', $fingerprint);
            app(Tracker::class)->track('InitiateCheckout', Tracker::cartData($lines, $discount), identity: Identity::fromRequest($request));
        }

        $giftCard = feature('gift_cards') ? GiftCard::findByCode($cart->giftCardCode()) : null;
        $giftCardAmount = $giftCard ? app(GiftCardService::class)->usable($giftCard, max(0, $cart->subtotal() - $discount)) : 0.0;

        return view('shop.checkout', [
            'lines' => $lines,
            'bumps' => $cart->bumps(),
            'coupon' => $coupon,
            'automaticOffer' => $offer['automatic'] && $coupon !== null,
            'subtotal' => $cart->subtotal(),
            'discount' => $discount,
            'giftCard' => $giftCard,
            'giftCardAmount' => $giftCardAmount,
            'total' => max(0, round($cart->subtotal() - $discount - $giftCardAmount, 2)),
            'gateway' => $gateways->default(),
            'user' => $user,
            'checkoutToken' => Str::random(40),
            'recentOrders' => setting('checkout.recent_orders', true) ? RecentOrders::latest() : [],
        ]);
    }

    public function store(Request $request, Cart $cart, CheckoutService $checkout, PaymentService $payments): Response
    {
        $user = auth('web')->user();
        if (! $user && ! setting('auth.guest_checkout', true)) {
            return redirect()->guest(route('login'));
        }

        $request->merge(['email' => strtolower(trim((string) $request->input('email', $user?->email)))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191'],
            'marketing_consent' => ['nullable', 'boolean'],
            'bumps' => ['nullable', 'array'],
            'bumps.*' => ['integer'],
            'terms' => [setting('checkout.terms_page_url') ? 'accepted' : 'nullable'],
            'checkout_token' => ['required', 'string', 'size:40'],
        ] + CheckoutFields::rules());
        $data['custom_fields'] = CheckoutFields::answers((array) ($data['fields'] ?? []));
        Captcha::verify($request, 'checkout');

        if (BlocklistEntry::blocks($data['email'], $request->ip())) {
            throw ValidationException::withMessages(['email' => __('account.blocked')]);
        }
        if (! Order::query()->where('checkout_token', $data['checkout_token'])->exists()) {
            app(FraudGuard::class)->check($data['email'], $request->ip());
        }

        $order = $checkout->placeOrder($data, $user, $request);
        $cart->clear();
        if ($order->wasRecentlyCreated && (float) $order->total > 0) {
            app(Tracker::class)->track('AddPaymentInfo', Tracker::orderData($order), 'add-payment-info-'.$order->number,
                Identity::fromOrder($order), $order);
        }

        if ((float) $order->total <= 0) {
            (float) $order->gift_card_total > 0
                ? $payments->markPaid($order, 'gift_card', __('checkout.gift_card.method'))
                : $payments->markPaid($order, 'free', __('checkout.free'));

            return redirect()->to($this->receivedUrl($order));
        }

        return $this->sendToGateway($order, $payments);
    }

    /** Retry page for unpaid or failed orders (link in the thank-you page and reminder e-mails). */
    public function pay(Request $request, Order $order, PaymentService $payments): Response
    {
        $this->authorizeOrder($request, $order);

        if (! $order->isPayable()) {
            return redirect()->to($this->receivedUrl($order));
        }

        return $this->sendToGateway($order, $payments);
    }

    protected function sendToGateway(Order $order, PaymentService $payments): Response
    {
        try {
            $payment = $payments->start($order);
        } catch (PaymentException $e) {
            return redirect()->to($this->receivedUrl($order))->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()->away($payment->redirect_url);
    }

    public function received(Request $request, Order $order, PaymentService $payments): View
    {
        $this->authorizeOrder($request, $order);

        // Customer is back but the order is still unpaid: ask the gateway once more (at most every 10 s).
        if ($order->status === 'pending') {
            $latest = $order->payments()->whereIn('status', ['initiated', 'pending'])->first();
            if ($latest && (! $latest->verified_at || $latest->verified_at->lt(now()->subSeconds(10)))) {
                $payments->confirm($latest, 'thank_you_page');
                $order->refresh();
            }
        }

        $this->trackPurchaseInBrowser($order);

        return view('shop.received', [
            'order' => $order->load(['items', 'user']),
            'key' => $order->order_key,
            'entitlements' => $order->isPaid() ? app(DeliveryService::class)->entitlementsFor($order) : collect(),
        ]);
    }

    public static function receivedUrl(Order $order): string
    {
        return route('order.received', ['order' => $order->number, 'key' => $order->order_key]);
    }

    /** Guests open their order with the secret key; signed-in customers by owning it. */
    /** Browser copy of Purchase (same event id as the server copy), once per order. */
    protected function trackPurchaseInBrowser(Order $order): void
    {
        if (! $order->isPaid() || (float) $order->total <= 0 || ($order->meta['purchase_tracked_browser'] ?? false)) {
            return;
        }
        $order->forceFill(['meta' => [...($order->meta ?? []), 'purchase_tracked_browser' => true]])->saveQuietly();

        $tracker = app(Tracker::class);
        if ($tracker->enabled('Purchase')) {
            $tracker->browser('Purchase', Tracker::orderData($order) + ['customer' => [
                'email' => $order->customer_email, 'phone' => $order->customer_phone,
            ]], Tracker::purchaseEventId($order));
        }
    }

    protected function authorizeOrder(Request $request, Order $order): void
    {
        $byKey = $order->order_key && hash_equals($order->order_key, (string) $request->query('key', $request->input('key')));
        $byOwner = $order->user_id && auth('web')->id() === $order->user_id;

        abort_unless($byKey || $byOwner, 404);
    }
}
