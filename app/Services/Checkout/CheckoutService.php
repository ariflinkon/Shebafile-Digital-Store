<?php

namespace App\Services\Checkout;

use App\Http\Middleware\CaptureAttribution;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Tracking\Identity;
use App\Support\CurrencyManager;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Turns the cart (+ chosen order bumps) into a pending order. */
class CheckoutService
{
    public function __construct(protected Cart $cart, protected CouponValidator $coupons) {}

    /**
     * @param  array{name: string, email: string, phone: ?string, note?: ?string, marketing_consent?: bool, bumps?: array<int>, checkout_token: string}  $data
     */
    public function placeOrder(array $data, ?User $user, Request $request): Order
    {
        // Double click / refresh: the same checkout form never creates two orders.
        if ($existing = Order::query()->where('checkout_token', $data['checkout_token'])->first()) {
            return $existing;
        }

        $lines = $this->cart->lines();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['cart' => __('checkout.cart_empty')]);
        }

        $bumpIds = array_map('intval', $data['bumps'] ?? []);
        $lines = $lines->concat($this->cart->bumps()->filter(fn (CartLine $l) => in_array($l->product->id, $bumpIds, true)));

        $email = strtolower(trim($data['email']));
        $coupon = Coupon::findByCode($this->cart->couponCode());
        $discount = 0.0;
        if ($coupon) {
            $check = $this->coupons->check($coupon, $lines, $email, $user?->id);
            if ($check['error']) {
                $this->cart->setCoupon(null);
                throw ValidationException::withMessages(['coupon' => $check['error']]);
            }
            $discount = $check['discount'];
        }

        $subtotal = round($lines->sum(fn (CartLine $l) => $l->total()), 2);
        $total = max(0, round($subtotal - $discount, 2));
        $customer = $user ?? $this->customerFor($email, $data);
        $currency = app(CurrencyManager::class);
        $displayCurrency = $currency->current();

        return DB::transaction(function () use ($data, $lines, $email, $coupon, $discount, $subtotal, $total, $customer, $request, $currency, $displayCurrency) {
            $order = Order::create([
                'checkout_token' => $data['checkout_token'],
                'user_id' => $customer?->id,
                'status' => 'pending',
                'currency' => 'BDT',
                'display_currency' => $displayCurrency,
                'exchange_rate' => $displayCurrency === 'BDT' ? 1 : ($currency->get($displayCurrency)['rate'] ?? null),
                'subtotal' => $subtotal,
                'discount_total' => $discount,
                'total' => $total,
                'coupon_codes' => $coupon ? [$coupon->code] : null,
                'customer_name' => trim($data['name']),
                'customer_email' => $email,
                'customer_phone' => Phone::normalize($data['phone'] ?? null),
                'billing' => array_filter(['country' => visitor()->country]),
                'customer_note' => $data['note'] ?? null,
                'marketing_consent' => (bool) ($data['marketing_consent'] ?? false),
                'attribution' => CaptureAttribution::read($request),
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                'device_type' => $this->deviceType((string) $request->userAgent()),
                'locale' => app()->getLocale(),
                'created_via' => 'checkout',
                // Browser ids for the server-side Purchase event that fires later, when EPS confirms.
                'meta' => ['tracking' => Arr::except(Identity::fromRequest($request, $customer), ['email', 'phone', 'name'])],
            ]);

            $this->addItems($order, $lines, $discount);

            if ($coupon) {
                $order->couponUsages()->create([
                    'coupon_id' => $coupon->id,
                    'user_id' => $customer?->id,
                    'email' => $email,
                    'discount' => $discount,
                ]);
            }

            if ($order->marketing_consent && $customer && ! $customer->email_marketing_consent) {
                $customer->forceFill(['email_marketing_consent' => true, 'email_marketing_consent_at' => now()])->saveQuietly();
            }

            $order->addNote(__('checkout.note_created'), system: true);

            return $order;
        });
    }

    /** @param  Collection<int, CartLine>  $lines */
    protected function addItems(Order $order, Collection $lines, float $discount): void
    {
        foreach ($lines as $line) {
            $order->items()->create([
                'product_id' => $line->product->id,
                'name' => t($line->product->name, 'bn') ?: t($line->product->name),
                'sku' => $line->product->sku,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'total' => $line->total(),
                'kind' => $line->kind,
            ]);
        }
    }

    /**
     * Guest checkout: link the order to the account with this e-mail, or create one
     * (no password; the customer claims it later). The guest is never signed in by this.
     */
    protected function customerFor(string $email, array $data): ?User
    {
        if ($user = User::withTrashed()->where('email', $email)->first()) {
            return $user->trashed() ? null : $user;
        }

        if (! setting('auth.auto_create_account_after_guest_checkout', true)) {
            return null;
        }

        $user = new User;
        $user->forceFill([
            'name' => trim($data['name']),
            'email' => $email,
            'password' => null,
            'phone' => Phone::normalize($data['phone'] ?? null),
            'status' => User::STATUS_ACTIVE,
            'locale' => app()->getLocale(),
            'currency' => app(CurrencyManager::class)->current(),
            'country' => visitor()->country,
            'source' => 'guest_checkout',
        ])->save();
        $user->assignRole('customer');

        return $user;
    }

    protected function deviceType(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/tablet|ipad/i', $ua) => 'tablet',
            (bool) preg_match('/mobi|android|iphone/i', $ua) => 'mobile',
            default => 'desktop',
        };
    }

    /** Product ids in an order (used to block buying twice what the customer already owns, later). */
    public static function productIds(Order $order): array
    {
        return $order->items->pluck('product_id')->filter()->all();
    }

    public static function findLiveProduct(int|string $idOrSlug): Product
    {
        return Product::query()->live()
            ->where(fn ($q) => is_numeric($idOrSlug) ? $q->whereKey($idOrSlug) : $q->where('slug', $idOrSlug))
            ->firstOrFail();
    }
}
