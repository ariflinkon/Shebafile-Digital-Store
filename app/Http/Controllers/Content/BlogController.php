<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BlogController extends Controller
{
    public function index(Request $request, ?PostCategory $category = null): View
    {
        abort_unless(feature('blog'), 404);
        $search = trim((string) $request->query('q'));

        $posts = Post::query()->live()->with('category')
            ->when($category, fn ($q) => $q->where('post_category_id', $category->id))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', '%'.$search.'%')->orWhere('excerpt', 'like', '%'.$search.'%')))
            ->latest('published_at')->paginate(12)->withQueryString();

        return view('blog.index', [
            'posts' => $posts,
            'category' => $category,
            'categories' => PostCategory::query()->withCount(['posts' => fn ($q) => $q->live()])->orderBy('sort')->get(),
            'featured' => $category || $search !== '' || $posts->currentPage() > 1 ? collect()
                : Post::query()->live()->with('category')->where('is_featured', true)->latest('published_at')->limit(3)->get(),
            'search' => $search,
        ]);
    }

    public function category(Request $request, PostCategory $category): View
    {
        return $this->index($request, $category);
    }

    public function show(Post $post): View
    {
        abort_unless(feature('blog'), 404);
        abort_unless(Post::query()->live()->whereKey($post->id)->exists() || auth('admin')->check(), 404); // staff can preview drafts

        if (! visitor()->isBot) {
            DB::table('posts')->where('id', $post->id)->increment('views');
        }
        $post->load('category', 'author:id,name');

        return view('blog.show', [
            'post' => $post,
            'products' => $post->products(),
            'related' => Post::query()->live()->with('category')->whereKeyNot($post->id)
                ->when($post->post_category_id, fn ($q) => $q->where('post_category_id', $post->post_category_id))
                ->latest('published_at')->limit(3)->get(),
        ]);
    }
}
