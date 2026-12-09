<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Services\Tracking\PageScripts;
use App\Support\Blocks\BlockResolver;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Static pages at /{slug}. Registered as the fallback route, so it never hides a real route;
 * anything that is not a page falls through to the 404 handler (redirects, 404 log).
 */
class PageController extends Controller
{
    public function show(Request $request, BlockResolver $blocks): View
    {
        $slug = trim(rawurldecode($request->path()), '/');
        abort_if($slug === '' || str_contains($slug, '/') || mb_strlen($slug) > 190, 404);

        $page = Page::query()->live()->where('slug', mb_strtolower($slug))->first();
        abort_unless($page, 404);
        app(PageScripts::class)->use($page->tracking);

        return view('pages.show', [
            'page' => $page,
            'blocks' => $blocks->resolve($page->blocks),
        ]);
    }
}
