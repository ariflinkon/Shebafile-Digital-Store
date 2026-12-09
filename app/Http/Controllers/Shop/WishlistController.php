<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Tracking\Identity;
use App\Services\Tracking\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WishlistController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(feature('wishlist'), 404);

        return view('account.wishlist', ['products' => $request->user('web')->wishlist()->live()->get()]);
    }

    /** Add or remove (the heart button). */
    public function toggle(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        abort_unless(feature('wishlist'), 404);
        $user = $request->user('web');
        $result = $user->wishlist()->toggle([$product->id => ['created_at' => now()]]);
        $saved = in_array($product->id, $result['attached'], true);

        if ($saved) {
            app(Tracker::class)->track('AddToWishlist', Tracker::productData($product), identity: Identity::fromRequest($request, $user));
        }

        return $request->expectsJson()
            ? response()->json(['saved' => $saved, 'count' => $user->wishlist()->count()])
            : back()->with('status', __($saved ? 'reviews.wishlist_added' : 'reviews.wishlist_removed'));
    }
}
