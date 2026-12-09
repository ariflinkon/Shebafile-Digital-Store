{{-- Shop, category, tag, search and deals listings (CatalogController::listing). --}}
@extends('layouts.app')

@use('App\Support\Storefront')
@php
    $category ??= null;
    $tag ??= null;
    $term ??= null;
    $isSearch = $searchable;

    $title = match (true) {
        (bool) $category => t($category->name),
        (bool) $tag => __('store.shop.tag_title', ['name' => t($tag->name)]),
        $isSearch => $term !== '' ? __('store.shop.search_title', ['term' => $term]) : __('store.shop.search_empty_title'),
        $deal => __('store.todays_deals'),
        default => __('store.shop.title'),
    };
    $intro = match (true) {
        (bool) $category => Storefront::excerpt($category->description, 220),
        $isSearch => $term === '' ? __('store.shop.search_hint') : null,
        $deal => __('store.shop.deals_text'),
        (bool) $tag => null,
        default => __('store.shop.text'),
    };

    // Category chips: inside a top category show its subcategories, otherwise the top categories.
    $top = collect($nav['categories']);
    $parent = $category ? $top->first(fn ($c) => $c['slug'] === $category->slug || collect($c['children'])->contains('slug', $category->slug)) : null;
    $chips = $parent && $parent['children']
        ? collect([['name' => __('store.shop.all_in', ['name' => t($parent['name'])]), 'slug' => $parent['slug'], 'icon' => 'grid']])->merge($parent['children'])
        : $top->take(9);
    $allActive = ! $category && ! $tag && ! $isSearch && ! $deal;

    // Query string kept by the filter links and form.
    $keep = array_filter(['q' => $isSearch ? $term : null, 'deal' => $deal ? 1 : null, 'type' => $type, 'sort' => $sort !== 'popular' ? $sort : null, 'max' => $max]);
    $url = fn (array $change) => request()->url().(($qs = http_build_query(array_filter(array_merge($keep, $change), fn ($v) => $v !== null))) ? '?'.$qs : '');
    $filtered = $type || $max || $sort !== 'popular';
@endphp

@section('title', $title)
@if ($intro)@section('description', $intro)@endif
@if ($isSearch || $filtered || $products->currentPage() > 1)@section('noindex', '1')@endif

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb">
            <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
            @if ($category || $tag || $isSearch || $deal)
                <a href="{{ route('shop') }}">{{ __('store.shop.title') }}</a><x-ico n="right"/>
            @endif
            @if ($parent && $parent['slug'] !== $category?->slug)
                <a href="{{ route('category.show', $parent['slug']) }}">{{ t($parent['name']) }}</a><x-ico n="right"/>
            @endif
            <span>{{ $title }}</span>
        </nav>
        <h1>{{ $title }}</h1>
        @if ($intro)<p class="sub">{{ $intro }}</p>@endif
        @if ($isSearch)
            <form class="psr" action="{{ route('search') }}" method="get" role="search">
                <x-ico n="search"/>
                <input type="search" name="q" value="{{ $term }}" placeholder="{{ __('store.search_placeholder') }}" aria-label="{{ __('store.search_placeholder') }}" @if ($term === '') autofocus @endif>
                <button class="btn" type="submit">{{ __('store.shop.search_again') }}</button>
            </form>
        @endif
        @if ($chips->isNotEmpty() && ! $isSearch)
            <div class="cattabs">
                @unless ($parent)
                    <a href="{{ route('shop') }}" @class(['on' => $allActive])><x-ico n="grid"/>{{ __('store.shop.all') }}</a>
                @endunless
                @foreach ($chips as $chip)
                    <a href="{{ route('category.show', $chip['slug']) }}" @class(['on' => $category?->slug === $chip['slug']])><x-ico n="{{ $chip['icon'] }}"/>{{ t($chip['name']) }}</a>
                @endforeach
                @if ($nav['sale_count'] && ! $parent)
                    <a href="{{ route('shop', ['deal' => 1]) }}" @class(['on' => $deal && ! $category])><x-ico n="tag"/>{{ __('store.todays_deals') }}</a>
                @endif
            </div>
        @endif
    </div>
</section>

<section class="band shop">
    <div class="wrap">
        @if ($picks->isNotEmpty())
            <div class="pickh">
                <h2>{{ __('store.shop.picks') }}</h2>
                <span class="muted">{{ __('store.shop.picks_note') }}</span>
            </div>
            <div class="pick">
                @foreach ($picks as $i => $p)
                    @php($pc = $p->categories->first())
                    <article @class(['pk', 'top' => ! $i])>
                        @unless ($i)<span class="tag">{{ __('store.shop.best') }}</span>@endunless
                        <span class="rk">{{ bn_digits($i + 1) }}</span>
                        <a href="{{ $p->url() }}" tabindex="-1" aria-hidden="true">@include('partials.store.thumb', ['src' => Storefront::image($p, 240), 'type' => $p->type, 'w' => 120])</a>
                        <div>
                            <span class="pcat"><x-ico n="{{ Storefront::categoryIcon($pc) }}"/>{{ $pc ? t($pc->name) : Storefront::typeLabel($p) }}</span>
                            <h3><a href="{{ $p->url() }}">{{ t($p->name) }}</a></h3>
                            @if ($p->rating_count || $p->sales_count)
                                <div class="prt">
                                    @if ($p->rating_count)@include('partials.store.stars', ['rating' => $p->rating_avg])<b>{{ bn_digits(number_format($p->rating_avg, 1)) }}</b>@endif
                                    @if ($p->sales_count)<span>· {{ __('store.sold', ['count' => Storefront::num($p->sales_count)]) }}</span>@endif
                                </div>
                            @endif
                            <ul>
                                <li><x-ico n="check"/>{{ __('store.product.includes.email') }}</li>
                                <li><x-ico n="check"/>{{ $p->access_type === 'limited' && $p->access_days ? __('store.product.includes.limited', ['days' => bn_digits($p->access_days)]) : __('store.product.includes.access') }}</li>
                                @if ($p->certificate_enabled)<li><x-ico n="check"/>{{ __('store.product.includes.certificate') }}</li>@endif
                            </ul>
                        </div>
                        <div class="pr">
                            <div><b>{{ $p->price() > 0 ? money($p->price()) : __('store.free') }}</b>@if ($p->isOnSale()) <s>{{ money($p->regular_price) }}</s>@endif</div>
                            <a class="btn sm" href="{{ $p->url() }}">{{ __('store.details') }}</a>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        <form class="tb" method="get" action="{{ request()->url() }}" data-autosubmit>
            @if ($isSearch)<input type="hidden" name="q" value="{{ $term }}">@endif
            @if ($deal)<input type="hidden" name="deal" value="1">@endif
            @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
            <nav class="seg" aria-label="{{ __('store.shop.filter') }}">
                <a href="{{ $url(['type' => null, 'page' => null]) }}" @class(['on' => ! $type])>{{ __('store.type_filters.all') }}</a>
                @foreach (\App\Http\Controllers\Shop\CatalogController::TYPE_FILTERS as $t)
                    <a href="{{ $url(['type' => $t, 'page' => null]) }}" @class(['on' => $type === $t])>{{ __('store.type_filters.'.$t) }}</a>
                @endforeach
            </nav>
            <div class="row">
                <span class="muted">{{ __('store.shop.count', ['count' => bn_digits($products->total())]) }}</span>
                <select class="f" name="max" aria-label="{{ __('store.shop.price') }}">
                    <option value="">{{ __('store.any_price') }}</option>
                    @foreach ([200, 500, 1000] as $cap)
                        <option value="{{ $cap }}" @selected($max === $cap)>{{ __('store.under_price', ['price' => money($cap)]) }}</option>
                    @endforeach
                </select>
                <select class="f" name="sort" aria-label="{{ __('store.shop.sort') }}">
                    @foreach (\App\Http\Controllers\Shop\CatalogController::SORTS as $s)
                        <option value="{{ $s }}" @selected($sort === $s)>{{ __('store.sorts.'.$s) }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn sm" type="submit">{{ __('store.shop.apply') }}</button></noscript>
            </div>
        </form>

        <div class="grid">
            @forelse ($products as $product)
                <x-product-card :product="$product"/>
            @empty
                <div class="empty">
                    <x-ico n="search" class="two"/>
                    <p>{{ $isSearch && $term === '' ? __('store.shop.search_hint') : __('store.shop.empty') }}</p>
                    @if ($filtered || $deal)<a class="btn out sm" href="{{ request()->url().($isSearch && $term !== '' ? '?q='.urlencode($term) : '') }}">{{ __('store.shop.reset') }}</a>@endif
                </div>
            @endforelse
        </div>

        {{ $products->onEachSide(1)->links('partials.store.pager') }}
    </div>
</section>
@endsection
