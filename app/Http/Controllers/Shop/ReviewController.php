<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Services\Reviews\ReviewService;
use App\Services\Security\Captcha;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Reviews and questions on product pages. JSON for the product page's "load more";
 * form posts redirect back with a status message.
 */
class ReviewController extends Controller
{
    public function index(Request $request, Product $product, ReviewService $reviews): JsonResponse
    {
        abort_unless(feature('reviews'), 404);
        $sort = $request->query('sort') === 'lowest' ? ['rating', 'asc'] : ($request->query('sort') === 'highest' ? ['rating', 'desc'] : ['created_at', 'desc']);
        $page = $product->reviews()->approved()->with('user:id,name')
            ->when($request->integer('stars'), fn ($q, $stars) => $q->where('rating', $stars))
            ->orderBy(...$sort)->orderByDesc('id')->paginate(10);

        return response()->json([
            'average' => (float) $product->rating_avg,
            'count' => $product->rating_count,
            'distribution' => $reviews->distribution($product),
            'data' => collect($page->items())->map(fn (Review $r) => [
                'id' => $r->id,
                'name' => $r->displayName(),
                'rating' => $r->rating,
                'title' => $r->title,
                'body' => $r->body,
                'verified' => $r->verified_purchase,
                'date' => $r->created_at->toDateString(),
                'reply' => $r->reply,
            ]),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function store(Request $request, Product $product, ReviewService $reviews): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:3000'],
        ]);
        Captcha::verify($request, 'review');
        $review = $reviews->submit($request->user('web'), $product, $data);
        $message = __($review->status === 'approved' ? 'reviews.thanks_live' : 'reviews.thanks_pending');

        return $request->expectsJson() ? response()->json(['message' => $message, 'status' => $review->status]) : back()->with('status', $message);
    }

    public function ask(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        abort_unless(feature('product_qa'), 404);
        $user = $request->user('web');
        $data = $request->validate([
            'question' => ['required', 'string', 'min:5', 'max:1000'],
            'name' => [$user ? 'nullable' : 'required', 'string', 'max:120'],
            'email' => [$user ? 'nullable' : 'required', 'email', 'max:191'],
            'website' => ['prohibited'], // honeypot
        ]);
        ProductQuestion::create([
            'product_id' => $product->id,
            'user_id' => $user?->id,
            'name' => $user?->name ?? $data['name'],
            'email' => mb_strtolower($user?->email ?? $data['email']),
            'question' => trim($data['question']),
            'locale' => app()->getLocale(),
            'status' => setting('reviews.questions_auto_publish', false) ? 'published' : 'pending',
        ]);
        $message = __('reviews.question_received');

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('status', $message);
    }

    public function questions(Product $product): JsonResponse
    {
        abort_unless(feature('product_qa'), 404);
        $page = $product->questions()->published()->whereNotNull('answer')->with('user:id,name')->latest('answered_at')->paginate(10);

        return response()->json([
            'data' => collect($page->items())->map(fn (ProductQuestion $q) => [
                'id' => $q->id, 'name' => $q->askerName(), 'question' => $q->question, 'answer' => $q->answer,
                'date' => $q->created_at->toDateString(),
            ]),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }
}
