<?php

namespace App\Http\Controllers;

use App\Support\Storefront;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $home = Storefront::home();
        $nav = Storefront::nav();

        // Every product id the page shows, loaded in one query.
        $ids = collect($home['tabs'])->flatten()->merge($home['spotlight'])->merge($home['free'])->unique()->values()->all();
        $products = Storefront::productsByIds($ids)->keyBy('id');
        $pick = fn (array $list) => collect($list)->map(fn ($id) => $products->get($id))->filter()->values();

        $tabs = [];
        foreach ($home['tabs'] as $key => $list) {
            $category = str_starts_with($key, 'cat-') ? collect($nav['categories'])->firstWhere('id', (int) substr($key, 4)) : null;
            $tabs[$key] = [
                'label' => $category ? t($category['name']) : __('store.home.tabs.'.$key),
                'icon' => $category['icon'] ?? ['popular' => 'trophy', 'new' => 'sparkle', 'budget' => 'coins', 'sale' => 'tag'][$key],
                'url' => $category ? route('category.show', $category['slug']) : route('shop', match ($key) {
                    'new' => ['sort' => 'new'],
                    'budget' => ['max' => (int) setting('store.budget_price', 200), 'sort' => 'price_asc'],
                    default => [],
                }),
                'products' => $pick($list),
            ];
        }

        return view('home', [
            'steps' => $home['steps'],
            'spotlight' => $pick($home['spotlight']),
            'tabs' => $tabs,
            'free' => $pick($home['free']),
            'tags' => $home['tags'],
            'stats' => Storefront::stats(),
        ]);
    }
}
