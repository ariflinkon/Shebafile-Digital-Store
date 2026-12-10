@use('App\Support\Storefront')
{{-- 8. Numbers --}}
<section class="band lav">
    <div class="wrap c">
        <h2>{{ $d['heading'] ?? null ?: __('store.home.stats_title') }}</h2>
        <p class="lead">{{ $d['text'] ?? null ?: __('store.home.stats_text') }}</p>
        <div class="stats">
            @if ($stats['orders'] >= 100)
                <div><div class="top"><x-ico n="receipt" class="two"/><b>{{ Storefront::num($stats['orders']) }}+</b></div><span>{{ __('store.home.stat_orders') }}</span></div>
            @endif
            <div><div class="top"><x-ico n="cube" class="two"/><b>{{ Storefront::num($stats['products']) }}</b></div><span>{{ __('store.home.stat_products') }}</span></div>
            <div><div class="top"><x-ico n="grid" class="two"/><b>{{ Storefront::num($stats['categories']) }}</b></div><span>{{ __('store.home.stat_categories') }}</span></div>
            <div><div class="top"><x-ico n="bolt" class="two"/><b>{{ bn_digits('24/7') }}</b></div><span>{{ __('store.home.stat_delivery') }}</span></div>
        </div>
    </div>
</section>
