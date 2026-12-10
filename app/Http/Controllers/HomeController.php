<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Settings\HomePageSettings;
use App\Support\Blocks\BlockResolver;
use App\Support\Storefront;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $home = Storefront::home();
        $nav = Storefront::nav();

        // Every product id the page shows, loaded in one query.
        $ids = collect($home['tabs'])->flatten()->merge($home['spotlight'])->unique()->values()->all();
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

        // Sections in the order set in Admin → Content → Home page (built-in ones + page-builder blocks).
        $sections = [];
        $resolver = app(BlockResolver::class);
        foreach (array_values((array) (setting('home.sections') ?: HomePageSettings::defaultSections())) as $i => $section) {
            $type = (string) ($section['type'] ?? '');
            if (! empty($section['data']['hidden'])) {
                continue;
            }
            if (str_starts_with($type, 'home_')) {
                $data = $section['data'] ?? [];
                $sections[] = ['builtin' => true, 'type' => substr($type, 5), 'id' => $type, 'data' => [
                    'heading' => t($data['heading'] ?? null) ?: null, 'text' => t($data['text'] ?? null) ?: null,
                ]];
            } elseif ($block = $resolver->resolve([$section])[0] ?? null) {
                $sections[] = ['builtin' => false, 'type' => $block['type'], 'id' => Str::slug($block['data']['anchor'] ?? '') ?: $block['type'].'-'.($i + 1), 'data' => $block['data']];
            }
        }

        return view('home', [
            'sections' => array_values(array_filter($sections, fn ($s) => $s['builtin'] === false || view()->exists('home.'.$s['type']))),
            'steps' => $home['steps'],
            'spotlight' => $pick($home['spotlight']),
            'tabs' => $tabs,
            'tags' => $home['tags'],
            'stats' => Storefront::stats(),
        ]);
    }
}
