<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Help center: categories → articles, instant search, "was this helpful?". */
class HelpController extends Controller
{
    public function index(): View
    {
        abort_unless(feature('knowledge_base'), 404);

        return view('help.index', [
            'categories' => HelpCategory::query()->withCount(['articles' => fn ($q) => $q->live()])->orderBy('sort')->get()
                ->filter(fn ($c) => $c->articles_count > 0)->values(),
            'popular' => HelpArticle::query()->live()->with('category')
                ->orderByDesc('is_featured')->orderByDesc('views')->limit(8)->get(),
        ]);
    }

    public function category(HelpCategory $category): View
    {
        abort_unless(feature('knowledge_base'), 404);

        return view('help.category', [
            'category' => $category,
            'articles' => $category->articles()->live()->get(),
            'categories' => HelpCategory::query()->orderBy('sort')->get(),
        ]);
    }

    public function article(HelpCategory $category, string $slug): View
    {
        abort_unless(feature('knowledge_base'), 404);
        $article = $category->articles()->where('slug', $slug)->first();
        abort_unless($article && ($article->status === 'published' || auth('admin')->check()), 404);

        if (! visitor()->isBot) {
            DB::table('help_articles')->where('id', $article->id)->increment('views');
        }
        $article->setRelation('category', $category);

        return view('help.article', [
            'article' => $article,
            'category' => $category,
            'related' => $category->articles()->live()->whereKeyNot($article->id)->limit(6)->get(),
            'voted' => session()->has('help_voted.'.$article->id),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        abort_unless(feature('knowledge_base'), 404);
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $articles = HelpArticle::query()->live()->with('category')
            ->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like))
            ->orderByDesc('views')->limit(10)->get();

        return response()->json(['data' => $articles->map(fn (HelpArticle $a) => [
            'title' => t($a->title),
            'category' => t($a->category?->name),
            'url' => $a->url(),
            'excerpt' => (string) str(strip_tags(t($a->body)))->squish()->limit(140),
        ])]);
    }

    public function feedback(Request $request, HelpArticle $article): JsonResponse
    {
        $data = $request->validate(['helpful' => ['required', 'boolean']]);
        $key = 'help_voted.'.$article->id;
        if (! session()->has($key)) {
            DB::table('help_articles')->where('id', $article->id)->increment($data['helpful'] ? 'helpful_yes' : 'helpful_no');
            session()->put($key, true);
        }

        return response()->json(['message' => __('content.help.thanks')]);
    }
}
