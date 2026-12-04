<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Tracking\Identity;
use App\Services\Tracking\Tracker;
use App\Support\Storefront;
use App\Support\Thumbnails;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The product sales page: review-style layout with an inline checkout. */
class ProductController extends Controller
{
    public function show(Request $request, Tracker $tracker, string $slug): View
    {
        $product = Product::query()->where('slug', $slug)
            ->with(['categories', 'tags', 'activeFiles', 'sections.lessons', 'lessons', 'bundleProducts'])
            ->first();

        // Hidden products stay reachable by direct link (landing pages, ads); drafts and private ones do not,
        // except for staff previewing them.
        abort_unless($product && ($product->isLive() || auth('admin')->check()), 404);

        $tracker->track('ViewContent', Tracker::productData($product), identity: Identity::fromRequest($request));

        $bumps = $product->relatedProducts('order_bump')->live()->get();
        $related = $product->relatedProducts('related')->inCatalog()->limit(4)->get();
        if ($related->count() < 4) {
            $categoryIds = $product->categories->pluck('id');
            $related = $related->concat(Storefront::catalog()->where('products.id', '!=', $product->id)
                ->whereNotIn('products.id', $related->pluck('id'))
                ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
                ->orderByDesc('sales_count')->limit(4 - $related->count())->get());
        }
        $related->loadMissing('categories');

        $primary = $product->categories->firstWhere('pivot.is_primary', true) ?? $product->categories->first();
        $lessons = $product->isCourse() ? $product->lessons : collect();
        $gallery = collect($product->gallery ?? [])->filter()->map(fn ($path) => [
            'full' => Thumbnails::url($path, 1200), 'thumb' => Thumbnails::url($path, 240),
        ])->values();

        return view('shop.product', [
            'product' => $product,
            'category' => $primary,
            'image' => Storefront::image($product, 720),
            'gallery' => $gallery,
            'bumps' => $bumps,
            'related' => $related,
            'lessons' => $lessons,
            'minutes' => (int) $lessons->sum('duration_minutes'),
            'description' => $this->description($product),
            'checkoutToken' => Str::random(40),
            'user' => auth('web')->user(),
        ]);
    }

    /** Sanitised description HTML (imported WooCommerce content keeps its formatting, not its scripts). */
    protected function description(Product $product): string
    {
        $html = t($product->description);
        if ($html === '') {
            return '';
        }
        // ChatGPT exports carry data-start/data-end attributes on every tag.
        $html = preg_replace('/\sdata-(start|end)="\d+"/', '', $html);

        return (string) str($html)->sanitizeHtml();
    }
}
