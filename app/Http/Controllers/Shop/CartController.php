<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Services\Checkout\Cart;
use App\Services\Checkout\CheckoutService;
use App\Services\Checkout\CouponValidator;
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
        $coupon = Coupon::findByCode($cart->couponCode());
        $discount = $coupon ? $coupons->check($coupon, $lines, auth('web')->user()?->email, auth('web')->id())['discount'] : 0.0;

        return view('shop.cart', [
            'lines' => $lines,
            'coupon' => $coupon,
            'subtotal' => $cart->subtotal(),
            'discount' => $discount,
            'total' => max(0, $cart->subtotal() - $discount),
        ]);
    }

    public function add(Request $request, Cart $cart, Tracker $tracker, string $product): RedirectResponse
    {
        $found = CheckoutService::findLiveProduct($product);
        $cart->add($found, (int) $request->input('quantity', 1));
        $tracker->track('AddToCart', Tracker::productData($found), identity: Identity::fromRequest($request));

        return $request->boolean('checkout')
            ? redirect()->route('checkout')
            : redirect()->route('cart')->with('status', __('checkout.added'));
    }

    public function buy(Request $request, Cart $cart, Tracker $tracker, string $product): RedirectResponse
    {
        $found = CheckoutService::findLiveProduct($product);
        $cart->add($found);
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
}
