<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\Checkout\Cart;
use App\Services\Checkout\CheckoutService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inline checkout on the product page: runs the normal checkout (same validation, order bumps,
 * duplicate protection) for this product alone. Anything else in the cart stays there for later.
 */
class ExpressCheckoutController extends Controller
{
    public function __invoke(Request $request, Cart $cart, string $product): Response
    {
        $product = CheckoutService::findLiveProduct($product);
        $saved = $cart->only($product, CheckoutService::findVariant($product, $request->input('variant')));
        $ordered = false;

        try {
            $response = app()->call([app(CheckoutController::class), 'store']);
            $ordered = true;

            return $response;
        } finally {
            $cart->restore($saved, $ordered ? $product->id : null);
        }
    }
}
