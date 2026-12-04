<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\Checkout\Cart;
use App\Services\Checkout\CheckoutService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inline checkout on the product page: puts the product in the cart and runs the
 * normal checkout (same validation, order bumps, coupons, duplicate protection).
 */
class ExpressCheckoutController extends Controller
{
    public function __invoke(Cart $cart, string $product): Response
    {
        $cart->add(CheckoutService::findLiveProduct($product));

        return app()->call([app(CheckoutController::class), 'store']);
    }
}
