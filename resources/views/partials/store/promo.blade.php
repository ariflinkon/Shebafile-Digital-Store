{{-- Promo card in a mega menu. Expects $p (Storefront::cardData array or null) and $label. --}}
@if ($p)
    <a class="promo" href="{{ route('product.show', $p['slug']) }}">
        @include('partials.store.thumb', ['src' => \App\Support\Thumbnails::url($p['path'], 720), 'type' => $p['type'], 'w' => 290])
        <div>
            <small>{{ $label }}</small>
            <b>{{ t($p['name']) }}</b>
            <div class="pp">{{ $p['price'] > 0 ? money($p['price']) : __('store.free') }}@if ($p['regular'] > $p['price'])<s>{{ money($p['regular']) }}</s>@endif</div>
            <span class="btn sm wide">{{ __('store.see_deal') }}</span>
        </div>
    </a>
@else
    <div></div>
@endif
