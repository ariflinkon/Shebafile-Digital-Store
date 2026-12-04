<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use App\Services\Tracking\Identity;
use App\Services\Tracking\Tracker;
use App\Support\Storefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Shop, category, tag and search listings, plus the live-search JSON for the header. */
class CatalogController extends Controller
{
    /** Product types visitors can filter by (segmented control). */
    public const TYPE_FILTERS = ['course', 'download', 'software', 'bundle'];

    public const SORTS = ['popular', 'new', 'price_asc', 'price_desc', 'rating'];

    public function index(Request $request): View
    {
        return $this->listing($request, Storefront::catalog());
    }

    public function category(Request $request, string $slug): View
    {
        $category = Category::query()->active()->where('slug', $slug)->firstOrFail();
        $ids = Storefront::subtreeIds($category);
        $query = Storefront::catalog()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids));

        if (! $request->hasAny(['page', 'type', 'sort', 'max', 'deal'])) {
            app(Tracker::class)->track('ViewCategory', ['content_name' => t($category->name, 'en') ?: t($category->name)],
                identity: Identity::fromRequest($request));
        }

        return $this->listing($request, $query, ['category' => $category]);
    }

    public function tag(Request $request, string $slug): View
    {
        $tag = Tag::query()->where('slug', $slug)->firstOrFail();

        return $this->listing($request, Storefront::catalog()->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id)), ['tag' => $tag]);
    }

    public function search(Request $request, Tracker $tracker): View
    {
        $term = $this->term($request);
        $query = Storefront::catalog();
        $term !== '' ? $this->matching($query, $term) : $query->whereRaw('1 = 0');

        if ($term !== '' && ! $request->has('page')) {
            $tracker->track('Search', ['search_string' => $term], identity: Identity::fromRequest($request));
        }

        return $this->listing($request, $query, ['term' => $term], searchable: true);
    }

    /** Header live search: up to 6 products as JSON. */
    public function suggest(Request $request): JsonResponse
    {
        $term = $this->term($request);
        if (mb_strlen($term) < 2) {
            return response()->json(['items' => []]);
        }
        $query = Product::query()->searchable()->with('categories:id,name');
        $items = $this->matching($query, $term)->orderByDesc('sales_count')->limit(6)->get()
            ->map(fn (Product $p) => [
                'name' => t($p->name),
                'url' => $p->url(),
                'image' => Storefront::image($p, 96),
                'price' => money($p->price()),
                'category' => t($p->categories->first()?->name) ?: Storefront::typeLabel($p),
            ]);

        return response()->json(['items' => $items, 'all' => route('search', ['q' => $term])])
            ->header('Cache-Control', 'public, max-age=60');
    }

    // ────────────────────────────────────────────────────────────────────────

    protected function listing(Request $request, Builder $query, array $context = [], bool $searchable = false): View
    {
        $type = in_array($request->query('type'), self::TYPE_FILTERS, true) ? $request->query('type') : null;
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'popular';
        $max = (int) $request->query('max') ?: null;
        $deal = $request->boolean('deal');

        if ($deal) {
            Storefront::onSale($query);
        }
        if ($type) {
            $query->where('type', $type);
        }
        if ($max) {
            $query->whereRaw(Storefront::priceSql().' <= ?', [$max]);
        }

        // Editor's pick: the three best sellers of this listing, shown as a ranked list on the first page.
        $picks = ! $request->has('page') && ! $type && ! $max && ! $deal
            ? (clone $query)->orderByDesc('is_featured')->orderByDesc('sales_count')->limit(3)->get()
            : collect();

        match ($sort) {
            'new' => $query->orderByDesc('published_at')->orderByDesc('id'),
            'price_asc' => $query->orderByRaw(Storefront::priceSql().' asc'),
            'price_desc' => $query->orderByRaw(Storefront::priceSql().' desc'),
            'rating' => $query->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            default => $query->orderByDesc('is_featured')->orderByDesc('sales_count')->orderByDesc('id'),
        };

        return view('shop.index', $context + [
            'products' => $query->paginate(24)->withQueryString(),
            'picks' => $picks->count() >= 3 ? $picks : collect(),
            'type' => $type,
            'sort' => $sort,
            'max' => $max,
            'deal' => $deal,
            'searchable' => $searchable,
            'nav' => Storefront::nav(),
        ]);
    }

    protected function term(Request $request): string
    {
        return trim(mb_substr((string) $request->query('q', ''), 0, 80));
    }

    /**
     * Name/description contains the term. Translatable columns are JSON; SQLite keeps
     * Bangla as \uXXXX escapes there, so the escaped form is matched too.
     */
    protected function matching(Builder $query, string $term): Builder
    {
        // MySQL treats \ in LIKE as an escape character; SQLite does not.
        $esc = fn (string $s) => DB::getDriverName() === 'sqlite' ? $s : addcslashes($s, '%_\\');
        $like = '%'.$esc($term).'%';
        $escapedLike = '%'.$esc(substr(json_encode($term), 1, -1)).'%';

        return $query->where(function (Builder $q) use ($like, $escapedLike, $term) {
            foreach (['name', 'short_description'] as $column) {
                $q->orWhere($column, 'like', $like)->orWhere($column, 'like', $escapedLike);
            }
            $q->orWhere('sku', $term)
                ->orWhereHas('tags', fn ($t) => $t->where('name', 'like', $like)->orWhere('name', 'like', $escapedLike));
        });
    }
}
