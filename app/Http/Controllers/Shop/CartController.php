<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\Product;
use App\Models\ProductDailyStat;
use App\Services\Checkout\Cart;
use App\Services\Checkout\CheckoutService;
use App\Services\Checkout\CouponValidator;
use App\Services\GiftCards\GiftCardService;
use App\Services\Tracking\Identity;
use App\Services\Tracking\Tracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function show(Cart $cart, CouponValidator $coupons): View
    {
        $lines = $cart->lines();
        $offer = $coupons->resolve($cart->couponCode(), $lines, auth('web')->user()?->email, auth('web')->id());
        $coupon = $offer['coupon'];
        $discount = $offer['discount'];

        return view('shop.cart', [
            'lines' => $lines,
            'coupon' => $coupon,
            'automaticOffer' => $offer['automatic'] && $coupon !== null,
            'subtotal' => $cart->subtotal(),
            'discount' => $discount,
            'total' => max(0, $cart->subtotal() - $discount),
        ]);
    }

    public function add(Request $request, Cart $cart, Tracker $tracker, string $product): RedirectResponse
    {
        $found = CheckoutService::findLiveProduct($product);
        $cart->add($found, (int) $request->input('quantity', 1), CheckoutService::findVariant($found, $request->input('variant')));
        ProductDailyStat::cart($found);
        $tracker->track('AddToCart', Tracker::productData($found), identity: Identity::fromRequest($request));

        // "Frequently bought together": extra products ticked on the product page.
        $extra = collect((array) $request->input('with', []))->map(fn ($id) => (int) $id)->filter()->unique()->take(5);
        if ($extra->isNotEmpty()) {
            foreach (Product::query()->live()->whereKey($extra->all())->whereKeyNot($found->id)->get() as $more) {
                $cart->add($more);
                ProductDailyStat::cart($more);
            }
        }

        return $request->boolean('checkout')
            ? redirect()->route('checkout')
            : redirect()->route('cart')->with('status', __('checkout.added'));
    }

    public function buy(Request $request, Cart $cart, Tracker $tracker, string $product): RedirectResponse
    {
        $found = CheckoutService::findLiveProduct($product);
        $cart->add($found, 1, CheckoutService::findVariant($found, $request->input('variant')));
        ProductDailyStat::cart($found);
        $tracker->track('AddToCart', Tracker::productData($found), identity: Identity::fromRequest($request));

        return redirect()->route('checkout');
    }

    public function remove(Cart $cart, int $product): RedirectResponse
    {
        $cart->remove($product);

        return redirect()->route('cart');
    }

    public function applyCoupon(Request $request, Cart $cart, CouponValidator $coupons): RedirectResponse
    {
        $request->validate(['coupon' => ['required', 'string', 'max:40']]);
        $coupon = Coupon::findByCode($request->input('coupon'));
        $check = $coupons->check($coupon, $cart->lines(), auth('web')->user()?->email, auth('web')->id());

        if ($check['error']) {
            return back()->withErrors(['coupon' => $check['error']])->withInput();
        }
        $cart->setCoupon($coupon);

        return back()->with('status', __('checkout.coupon.applied'));
    }

    public function removeCoupon(Cart $cart): RedirectResponse
    {
        $cart->setCoupon(null);

        return back();
    }

    public function applyGiftCard(Request $request, Cart $cart, GiftCardService $giftCards): RedirectResponse
    {
        abort_unless(feature('gift_cards'), 404);
        $request->validate(['gift_card' => ['required', 'string', 'max:30']]);
        $card = GiftCard::findByCode($request->input('gift_card'));
        $problem = $card ? $card->problem() : 'invalid';
        if ($problem) {
            return back()->withErrors(['gift_card' => __('checkout.gift_card.'.$problem)])->withInput();
        }
        $cart->setGiftCard($card);

        return back()->with('status', __('checkout.gift_card.applied', ['amount' => money($giftCards->usable($card, $cart->subtotal()))]));
    }

    public function removeGiftCard(Cart $cart): RedirectResponse
    {
        $cart->setGiftCard(null);

        return back();
    }
}
