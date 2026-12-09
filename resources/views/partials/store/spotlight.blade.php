{{-- One bestseller card in the home spotlight. Expects $p (Product) and $i (index). --}}
@use('App\Support\Storefront')
@use('App\Support\Thumbnails')
@php
    $category = $p->categories->first();
    $images = collect([$p->thumbnail])->merge($p->gallery ?? [])->filter()->unique()
        ->map(fn ($path) => ['big' => Thumbnails::url($path, 720), 'small' => Thumbnails::url($path, 96)])
        ->filter(fn ($img) => $img['big'])->take(3)->values();
    $includes = array_filter([
        __('store.product.includes.email'),
        $p->access_type === 'limited' && $p->access_days ? __('store.product.includes.limited', ['days' => bn_digits($p->access_days)]) : __('store.product.includes.access'),
        $p->certificate_enabled ? __('store.product.includes.certificate') : null,
        $p->has_license ? __('store.product.includes.license') : __('store.product.includes.dashboard'),
    ]);
@endphp
<div class="scard" data-spotpanel="{{ $i }}" @if ($i) hidden @endif>
    <div>
        <div class="shead">
            @include('partials.store.thumb', ['src' => Storefront::image($p, 240), 'type' => $p->type, 'w' => 64])
            <h3><a href="{{ $p->url() }}">{{ t($p->name) }}</a></h3>
        </div>
        <div class="crumbs">
            <span><x-ico n="{{ Storefront::typeIcon($p) }}"/>{{ Storefront::typeLabel($p) }}</span>
            @if ($category)<x-ico n="right"/><span><x-ico n="{{ Storefront::categoryIcon($category) }}"/>{{ t($category->name) }}</span>@endif
            <x-ico n="right"/><span><x-ico n="inf"/>{{ $p->access_type === 'limited' ? __('store.product.days', ['count' => bn_digits($p->access_days)]) : __('store.product.lifetime') }}</span>
        </div>
        @if ($excerpt = Storefront::excerpt($p->short_description, 220))<p>{{ $excerpt }}</p>@endif
        <b class="inc">{{ __('store.home.spot_includes') }}</b>
        <ul class="rings">
            @foreach ($includes as $line)<li>{{ $line }}</li>@endforeach
        </ul>
        <div class="sprice">
            <b>{{ $p->price() > 0 ? money($p->price()) : __('store.free') }}</b>
            @if ($p->isOnSale())<s>{{ money($p->regular_price) }}</s><em>{{ bn_digits('-'.$p->discountPercent().'%') }}</em>@endif
        </div>
        <div class="row">
            <a class="btn" href="{{ $p->url() }}">{{ __('store.details') }}<x-ico n="arrow"/></a>
            <form method="post" action="{{ route('cart.add', $p->id) }}" data-cart>@csrf
                <button class="btn out" type="submit"><x-ico n="cart"/>{{ __('store.add_to_cart') }}</button>
            </form>
        </div>
    </div>
    <div class="gal">
        @foreach ($images as $k => $path)
            <img class="big" src="{{ $path['big'] }}" alt="{{ t($p->name) }}" width="720" height="720" loading="lazy" decoding="async" data-big="{{ $k }}" @if ($k) hidden @endif>
        @endforeach
        @if ($images->isEmpty())
            @include('partials.store.thumb', ['src' => null, 'type' => $p->type, 'class' => 'big'])
        @endif
        @if ($images->count() > 1)
            <div class="thumbs">
                @foreach ($images as $k => $path)
                    <button type="button" data-th="{{ $k }}" @class(['on' => ! $k]) aria-label="{{ $k + 1 }}"><img src="{{ $path['small'] }}" alt="" width="64" height="48" loading="lazy"></button>
                @endforeach
            </div>
        @endif
    </div>
</div>
