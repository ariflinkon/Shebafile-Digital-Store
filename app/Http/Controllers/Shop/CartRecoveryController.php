<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCart;
use App\Models\Product;
use App\Services\Checkout\Cart;
use App\Services\Checkout\CartLine;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Abandoned checkouts: the checkout page saves the e-mail/phone as they are typed,
 * and the reminder message links back here to refill the cart.
 */
class CartRecoveryController extends Controller
{
    public const SESSION_KEY = 'abandoned_cart_token';

    public function capture(Request $request, Cart $cart): Response
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email'))) ?: null]);
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:120'],
            'marketing_consent' => ['nullable', 'boolean'],
        ]);
        $user = auth('web')->user();
        $email = $data['email'] ?? $user?->email;
        $phone = Phone::normalize($data['phone'] ?? null);
        $lines = $cart->lines();

        if ($lines->isEmpty() || (! $email && ! $phone)) {
            return response()->noContent();
        }

        $token = $request->session()->get(self::SESSION_KEY);
        $abandoned = ($token ? AbandonedCart::query()->where('token', $token)->whereNull('recovered_at')->first() : null)
            ?? new AbandonedCart(['token' => Str::random(40)]);

        $abandoned->fill([
            'user_id' => $user?->id,
            'email' => $email,
            'phone' => $phone,
            'name' => $data['name'] ?? $user?->name,
            'lines' => $lines->map(fn (CartLine $l) => array_filter(['product_id' => $l->product->id, 'variant_id' => $l->variant?->id, 'quantity' => $l->quantity], fn ($v) => $v !== null))->all(),
            'value' => $cart->subtotal(),
            'locale' => app()->getLocale(),
            'marketing_consent' => $request->boolean('marketing_consent'),
        ])->save();
        $request->session()->put(self::SESSION_KEY, $abandoned->token);

        return response()->noContent();
    }

    public function recover(Request $request, string $token, Cart $cart): RedirectResponse
    {
        $abandoned = AbandonedCart::query()->where('token', $token)->first();
        if (! $abandoned || $abandoned->recovered_at) {
            return redirect()->route('cart');
        }

        $products = Product::query()->live()->whereIn('id', array_column($abandoned->lines, 'product_id'))->get()->keyBy('id');
        foreach ($abandoned->lines as $line) {
            if ($product = $products->get($line['product_id'])) {
                if (! $cart->has($product->id)) {
                    $variant = filled($line['variant_id'] ?? null) ? $product->variants()->where('is_active', true)->find($line['variant_id']) : null;
                    $cart->add($product, (int) ($line['quantity'] ?? 1), $variant);
                }
            }
        }
        $request->session()->put(self::SESSION_KEY, $abandoned->token);

        return redirect()->route($cart->isEmpty() ? 'cart' : 'checkout');
    }
}
