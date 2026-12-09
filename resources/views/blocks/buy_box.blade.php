{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
@php($bp = $block['product'])
<section id="{{ $id }}" class="blk blk-buy">
    <div class="wrap narrow">
        <div class="bbox">
            @include('partials.store.thumb', ['src' => \App\Support\Storefront::image($bp, 240), 'type' => $bp->type, 'w' => 120])
            <div>
                <h2>{{ $block['heading'] ?? t($bp->name) }}</h2>
                @if (! empty($block['text']))<p class="muted">{{ $block['text'] }}</p>@endif
                <div class="bp"><b>{{ $bp->price() > 0 ? money($bp->price()) : __('store.free') }}</b>@if ($bp->isOnSale())<s>{{ money($bp->regular_price) }}</s><em class="pill p-no">{{ bn_digits('-'.$bp->discountPercent().'%') }}</em>@endif</div>
            </div>
            <div class="bbtn">
                @if ($context && $context->id === $bp->id)
                    <a class="btn xl" href="#order">{{ __('store.buy_now') }}</a>
                @else
                    <a class="btn xl" href="{{ route('buy', $bp->id) }}">{{ __('store.buy_now') }}</a>
                    <a class="lk small" href="{{ $bp->url() }}">{{ __('store.details') }}</a>
                @endif
            </div>
        </div>
    </div>
</section>
