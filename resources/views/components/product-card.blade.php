@props(['product'])
@php
    $p = $product;
    $category = $p->relationLoaded('categories') ? $p->categories->first() : null;
    $url = $p->url();
    $tiered = $p->relationLoaded('variants') && $p->variants->where('is_active', true)->count() > 1;
    $price = $tiered ? $p->fromPrice() : $p->price();
    $saved = in_array($p->id, \App\Support\Storefront::wishlistIds(), true);
    $inCart = app(\App\Services\Checkout\Cart::class)->has($p->id);
@endphp
<article {{ $attributes->merge(['class' => 'pc']) }}>
    <a class="pim {{ $p->ratioClass() }}" href="{{ $url }}" tabindex="-1" aria-hidden="true">
        @include('partials.store.thumb', ['src' => \App\Support\Storefront::image($p, 480), 'type' => $p->type, 'alt' => '', 'w' => 480, 'ratio' => $p->imageRatio()])
        @if ($p->isOnSale())<span class="off">{{ bn_digits('-'.$p->discountPercent().'%') }}</span>@endif
    </a>
    @if (feature('wishlist'))
        <form method="post" action="{{ route('wishlist.toggle', $p->id) }}" class="wshf" data-wish>
            @csrf
            <button type="submit" @class(['wsh', 'on' => $saved]) aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ $saved ? __('store.wishlist_remove') : __('store.wishlist_add') }}"><x-ico n="heart"/></button>
        </form>
    @endif
    <div class="pb">
        <span class="pcat"><x-ico n="{{ \App\Support\Storefront::categoryIcon($category) }}"/>{{ $category ? t($category->name) : \App\Support\Storefront::typeLabel($p) }}</span>
        <h3><a href="{{ $url }}">{{ t($p->name) }}</a></h3>
        @php($showSold = $p->sales_count > 0 && $p->shouldShowSalesCount())
        @if ($p->rating_count > 0 || $showSold)
            <div class="prt">
                @if ($p->rating_count > 0)
                    @include('partials.store.stars', ['rating' => (float) $p->rating_avg])<b>{{ bn_digits(number_format((float) $p->rating_avg, 1)) }}</b>
                @endif
                @if ($showSold)<span>{{ $p->rating_count > 0 ? '· ' : '' }}{{ __('store.sold', ['count' => \App\Support\Storefront::num($p->sales_count)]) }}</span>@endif
            </div>
        @endif
        <div class="pfoot">
            <span class="pp">@if ($tiered)<small>{{ __('store.from') }}</small> @endif<b>{{ $price > 0 ? money($price) : __('store.free') }}</b>@if (! $tiered && $p->isOnSale())<s>{{ money($p->regular_price) }}</s>@endif</span>
            <span class="row nw">
                <a class="lk" href="{{ $url }}">{{ __('store.details') }}<x-ico n="right"/></a>
                <form method="post" action="{{ route('cart.add', $p->id) }}" data-cart>
                    @csrf
                    <button type="submit" @class(['qa', 'in' => $inCart]) aria-label="{{ $inCart ? __('store.in_cart') : __('store.add_to_cart') }}"><x-ico n="{{ $inCart ? 'tick' : 'cart' }}"/></button>
                </form>
            </span>
        </div>
    </div>
</article>
