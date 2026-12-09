<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** sitemap.xml (with bn/en alternates) and robots.txt, both cached. */
class SeoController extends Controller
{
    public const CACHE_KEY = 'seo.sitemap';

    public function sitemap(): Response
    {
        $xml = Cache::remember(self::CACHE_KEY, now()->addHour(), function () {
            $urls = [['loc' => url('/'), 'lastmod' => null, 'alternates' => true]];

            Product::query()->live()->inCatalog()->where(fn ($q) => $q->whereNull('seo->noindex')->orWhere('seo->noindex', false))
                ->orderBy('id')->get(['id', 'slug', 'updated_at'])
                ->each(function (Product $p) use (&$urls) {
                    $urls[] = ['loc' => $p->url(), 'lastmod' => $p->updated_at, 'alternates' => true, 'model' => $p];
                });
            Category::query()->where('is_active', true)->orderBy('id')->get(['id', 'slug', 'updated_at'])
                ->each(function (Category $c) use (&$urls) {
                    $urls[] = ['loc' => $c->url(), 'lastmod' => $c->updated_at, 'alternates' => true, 'model' => $c];
                });

            return view('seo.sitemap', ['urls' => $urls, 'locales' => config('shebafile.locales')])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        if (setting('seo.noindex_site')) {
            $body = "User-agent: *\nDisallow: /\n";
        } else {
            $body = implode("\n", [
                'User-agent: *',
                'Disallow: /account',
                'Disallow: /cart',
                'Disallow: /checkout',
                'Disallow: /order/',
                'Disallow: /download/',
                'Disallow: /buy/',
                'Disallow: /m/',
                'Disallow: /*?*add-to-cart=',
                trim((string) setting('seo.robots_extra')),
                '',
                'Sitemap: '.route('sitemap'),
            ])."\n";
        }

        return response(preg_replace("/\n{3,}/", "\n\n", $body), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
