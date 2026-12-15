<?php

namespace App\Services\Checkout;

use App\Http\Controllers\Shop\CartRecoveryController;
use App\Http\Middleware\CaptureAttribution;
use App\Models\AbandonedCart;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Affiliates\AffiliateService;
use App\Services\Auth\OrderCredentials;
use App\Services\GiftCards\GiftCardService;
use App\Services\Integrations\Payloads;
use App\Services\Tracking\Identity;
use App\Support\CurrencyManager;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Turns the cart (+ chosen order bumps) into a pending order. */
class CheckoutService
{
    /** Plain generated password of an account made during this placeOrder() call (never stored as is). */
    protected ?string $generatedPassword = null;

    protected bool $passwordMailOnly = false;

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
        $offer = $this->coupons->resolve($this->cart->couponCode(), $lines, $email, $user?->id);
        if ($offer['error']) {
            $this->cart->setCoupon(null);
            throw ValidationException::withMessages(['coupon' => $offer['error']]);
        }
        $coupon = $offer['coupon'];
        $discount = $offer['discount'];

        $subtotal = round($lines->sum(fn (CartLine $l) => $l->total()), 2);
        $total = max(0, round($subtotal - $discount, 2));

        // Gift card pays for what it can; EPS charges the rest.
        $giftCard = feature('gift_cards') ? GiftCard::findByCode($this->cart->giftCardCode()) : null;
        if ($giftCard && ($problem = $giftCard->problem())) {
            $this->cart->setGiftCard(null);
            throw ValidationException::withMessages(['gift_card' => __('checkout.gift_card.'.$problem)]);
        }
        $giftAmount = $giftCard ? app(GiftCardService::class)->usable($giftCard, $total) : 0.0;
        $total = round($total - $giftAmount, 2);

        $this->generatedPassword = null;
        $this->passwordMailOnly = false;
        $customer = $user ?? $this->customerFor($email, $data);
        $this->givePasswordTo($customer);
        $affiliate = app(AffiliateService::class)->attribute($request, $coupon, $email, $customer);
        $currency = app(CurrencyManager::class);
        $displayCurrency = $currency->current();

        try {
            return $this->createOrder($data, $lines, $email, $coupon, $discount, $subtotal, $total, $customer, $request, $currency, $displayCurrency, $giftCard, $giftAmount, $affiliate);
        } catch (UniqueConstraintViolationException $e) {
            // Two submits of the same form at the same moment: the first one created the order, show that one.
            if ($existing = Order::query()->where('checkout_token', $data['checkout_token'])->first()) {
                return $existing;
            }

            throw $e;
        }
    }

    protected function createOrder(array $data, Collection $lines, string $email, mixed $coupon, float $discount, float $subtotal, float $total, ?User $customer,
        Request $request, CurrencyManager $currency, string $displayCurrency, ?GiftCard $giftCard, float $giftAmount, mixed $affiliate): Order
    {
        $password = $this->generatedPassword;

        return DB::transaction(function () use ($data, $lines, $email, $coupon, $discount, $subtotal, $total, $customer, $request, $currency, $displayCurrency, $giftCard, $giftAmount, $affiliate, $password) {
            $order = Order::create([
                'checkout_token' => $data['checkout_token'],
                'user_id' => $customer?->id,
                'status' => 'pending',
                'currency' => 'BDT',
                'display_currency' => $displayCurrency,
                'exchange_rate' => $displayCurrency === 'BDT' ? 1 : ($currency->get($displayCurrency)['rate'] ?? null),
                'subtotal' => $subtotal,
                'discount_total' => $discount,
                'gift_card_total' => $giftAmount,
                'total' => $total,
                'coupon_codes' => $coupon ? [$coupon->code] : null,
                'customer_name' => trim($data['name']),
                'customer_email' => $email,
                'customer_phone' => Phone::normalize($data['phone'] ?? null),
                'billing' => array_filter(['country' => visitor()->country, 'district' => filled($data['district'] ?? null) ? Str::limit(strip_tags(trim($data['district'])), 60, '') : null]),
                'customer_note' => $data['note'] ?? null,
                'marketing_consent' => (bool) ($data['marketing_consent'] ?? false),
                'attribution' => CaptureAttribution::read($request),
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                'device_type' => $this->deviceType((string) $request->userAgent()),
                'locale' => app()->getLocale(),
                'created_via' => 'checkout',
                // Browser ids for the server-side Purchase event that fires later, when EPS confirms.
                'meta' => array_filter([
                    'tracking' => Arr::except(Identity::fromRequest($request, $customer), ['email', 'phone', 'name']),
                    'affiliate' => $affiliate,
                    'gift_card' => $giftCard?->maskedCode(),
                    'fields' => $data['custom_fields'] ?? null,
                    // Generated sign-in password of an account made by this checkout (encrypted, removed once changed).
                    OrderCredentials::META_KEY => $password ? OrderCredentials::encrypt($password) : null,
                    OrderCredentials::META_MAIL_ONLY => $password && $this->passwordMailOnly ? true : null,
                ]),
            ]);

            if ($giftCard && $giftAmount > 0) {
                app(GiftCardService::class)->charge($giftCard, $order, $giftAmount);
            }

            $this->addItems($order, $lines);

            if ($coupon) {
                $order->couponUsages()->create([
                    'coupon_id' => $coupon->id,
                    'user_id' => $customer?->id,
                    'email' => $email,
                    'discount' => $discount,
                ]);
            }

            // One box at checkout covers e-mail, SMS and WhatsApp offers.
            if ($order->marketing_consent && $customer) {
                $customer->forceFill(array_filter([
                    'email_marketing_consent' => true,
                    'email_marketing_consent_at' => $customer->email_marketing_consent ? null : now(),
                    'phone_marketing_consent' => $order->customer_phone ? true : null,
                    'phone_marketing_consent_at' => $order->customer_phone && ! $customer->phone_marketing_consent ? now() : null,
                ], fn ($v) => $v !== null))->saveQuietly();
                if (! $customer->phone && $order->customer_phone) {
                    $customer->forceFill(['phone' => $order->customer_phone])->saveQuietly();
                }
            }

            $this->markCartRecovered($order, $request);

            $order->addNote(__('checkout.note_created'), system: true);
            webhook('order.created', fn () => Payloads::order($order));

            return $order;
        });
    }

    /** The order finishes an abandoned checkout of the same visitor (or the same e-mail in the last 30 days). */
    protected function markCartRecovered(Order $order, Request $request): void
    {
        $token = $request->hasSession() ? $request->session()->pull(CartRecoveryController::SESSION_KEY) : null;

        AbandonedCart::query()->whereNull('recovered_at')
            ->where(fn ($q) => $q->where('email', $order->customer_email)->where('updated_at', '>=', now()->subDays(30))
                ->when($token, fn ($q) => $q->orWhere('token', $token)))
            ->update(['recovered_at' => now(), 'recovered_order_id' => $order->id]);
    }

    /** @param  Collection<int, CartLine>  $lines */
    protected function addItems(Order $order, Collection $lines): void
    {
        foreach ($lines as $line) {
            $order->items()->create([
                'product_id' => $line->product->id,
                'variant_id' => $line->variant?->id,
                'name' => $line->name('bn') ?: $line->name(),
                'sku' => $line->variant?->sku ?: $line->product->sku,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'total' => $line->total(),
                'kind' => $line->kind,
            ]);
        }
    }

    /**
     * Guest checkout: link the order to the account with this e-mail, or create one. A new account gets a simple
     * generated password (the e-mail is the username), shown on the thank-you page and in the order e-mail until the
     * customer sets their own. Existing accounts are never changed. The guest is never signed in by this.
     */
    protected function customerFor(string $email, array $data): ?User
    {
        if ($user = User::withTrashed()->where('email', $email)->first()) {
            return $user->trashed() ? null : $user;
        }

        if (! setting('auth.auto_create_account_after_guest_checkout', true)) {
            return null;
        }

        $this->generatedPassword = OrderCredentials::generate();
        $user = new User;
        $user->forceFill([
            'name' => trim($data['name']),
            'email' => $email,
            'password' => $this->generatedPassword,
            'must_set_password' => true,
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

    /**
     * Every order e-mail carries sign-in details. An existing account that has no password yet (imported customers,
     * Google/Facebook sign-ins) gets a generated one too; it goes only to the e-mail address, never to the
     * thank-you page, because whoever typed the address at checkout may not own it.
     */
    protected function givePasswordTo(?User $customer): void
    {
        if (! $customer || $this->generatedPassword || $customer->hasPassword() || $customer->status !== User::STATUS_ACTIVE) {
            return;
        }
        $this->generatedPassword = OrderCredentials::generate();
        $this->passwordMailOnly = true;
        $customer->forceFill(['password' => $this->generatedPassword, 'must_set_password' => true])->save();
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

    /** The chosen tier of a product (an active one), or null for its default. */
    public static function findVariant(Product $product, mixed $variantId): ?ProductVariant
    {
        if (! filled($variantId) || ! is_numeric($variantId)) {
            return null;
        }

        return $product->variants()->where('is_active', true)->whereKey((int) $variantId)->firstOr(fn () => abort(404));
    }

    public static function findLiveProduct(int|string $idOrSlug): Product
    {
        return Product::query()->live()
            ->when(! feature('membership'), fn ($query) => $query->where('type', '!=', 'membership'))
            ->where(fn ($q) => is_numeric($idOrSlug) ? $q->whereKey($idOrSlug) : $q->where('slug', $idOrSlug))
            ->firstOrFail();
    }
}
