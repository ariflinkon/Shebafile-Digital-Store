@extends('layouts.app')

@section('title', __('store.home.title'))

@use('App\Support\Storefront')
@php
    $heroTitle = t(setting('store.hero_title')) ?: __('store.home.hero_title');
    $heroText = t(setting('store.hero_text')) ?: __('store.home.hero_text');
@endphp

@section('content')
{{-- 1. Hero: product-type stepper and a browser window showing a real product --}}
<section class="hero dots" data-hero>
    <div class="wrap hgrid">
        <div>
            <h1>{{ $heroTitle }}</h1>
            <p class="sub">{{ $heroText }}</p>
            @if (count($steps) > 1)
                <div class="stepper" role="tablist" style="--n:{{ count($steps) }}">
                    @foreach ($steps as $i => $step)
                        <button type="button" role="tab" data-step="{{ $i }}" aria-selected="{{ $i ? 'false' : 'true' }}" @class(['on' => ! $i])>{{ t($step['category']['name']) }}</button>
                    @endforeach
                    <div class="track" aria-hidden="true"><span class="fill"></span><span class="knob"></span><span class="chev"><i></i><i></i><i></i></span></div>
                </div>
            @endif
        </div>
        @if ($steps)
            <div class="hpic">
                @foreach ($steps as $i => $step)
                    @php($p = $step['product'])
                    <a class="win" href="{{ route('product.show', $p['slug']) }}" data-win="{{ $i }}" @if ($i) hidden @endif>
                        <span class="wbar" aria-hidden="true"><i></i><i></i><i></i><span>{{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'shebafile.com' }}/product/{{ $p['slug'] }}</span></span>
                        <span class="wbody">
                            @include('partials.store.thumb', ['src' => \App\Support\Thumbnails::url($p['path'], 720), 'type' => $p['type'], 'w' => 480, 'eager' => ! $i, 'alt' => t($p['name'])])
                            <span class="wtx">
                                <b>{{ t($p['name']) }}</b>
                                <span class="wp">{{ $p['price'] > 0 ? money($p['price']) : __('store.free') }}@if ($p['regular'] > $p['price'])<s>{{ money($p['regular']) }}</s>@endif</span>
                                <span class="wb">{{ __('store.buy_now') }}</span>
                                <span class="ln"></span><span class="ln"></span><span class="ln"></span>
                            </span>
                        </span>
                    </a>
                @endforeach
                <div class="gcard">
                    <b>{{ __('store.home.hero_includes') }}</b>
                    <div><x-ico n="check"/>{{ __('store.home.hero_point_access') }}</div>
                    <div><x-ico n="check"/>{{ __('store.home.hero_point_email') }}</div>
                    <div><x-ico n="check"/>{{ __('store.home.hero_point_support') }}</div>
                </div>
                <span class="cursor" aria-hidden="true"><x-ico n="cursor"/></span>
            </div>
        @endif
    </div>
    <span class="notch" aria-hidden="true"></span>
</section>

{{-- 2. White band under the hero: the active type + quick searches --}}
<section class="hband">
    <div class="wrap hbin">
        <div>
            @forelse ($steps as $i => $step)
                @php($cat = $step['category'])
                <div data-band="{{ $i }}" @if ($i) hidden @endif>
                    <h3>{{ t($cat['name']) }}</h3>
                    <p>{{ Storefront::excerpt($cat['description'], 170) ?: __('store.products_count', ['count' => bn_digits($cat['count'])]) }}</p>
                    <a class="btn" href="{{ route('category.show', $cat['slug']) }}">{{ __('store.home.band_cta', ['name' => t($cat['name'])]) }}<x-ico n="arrow"/></a>
                </div>
            @empty
                <a class="btn" href="{{ route('shop') }}">{{ __('store.home.all_products') }}<x-ico n="arrow"/></a>
            @endforelse
        </div>
        @if ($tags)
            <div class="qt">
                <h4><x-ico n="grid" class="two"/>{{ __('store.home.quick') }}</h4>
                <div class="qtabs">
                    @foreach ($tags as $tag)
                        <a href="{{ route('tag.show', $tag['slug']) }}">{{ t($tag['name']) }}</a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>

{{-- 3. Why buy here --}}
<section class="band lav">
    <div class="wrap c">
        <h2>{{ __('store.home.why_title') }}</h2>
        <div class="why">
            @foreach (__('store.home.why') as $item)
                <div><x-ico n="{{ $item['icon'] }}" class="two"/><h3>{{ $item['title'] }}</h3><p>{{ $item['text'] }}</p></div>
            @endforeach
        </div>
        <div class="feat-in">
            <img class="epsstrip eps-l eps-dl" src="/store/img/pay/footer-desktop-light.webp" width="2800" height="144" alt="EPS: bKash, Nagad, Rocket, Visa, Mastercard" loading="lazy">
            <img class="epsstrip eps-d eps-dl" src="/store/img/pay/footer-desktop-dark.webp" width="2800" height="144" alt="" loading="lazy">
            <img class="epsstrip eps-l eps-ml" src="/store/img/pay/footer-mobile-light.webp" width="1600" height="288" alt="" loading="lazy">
            <img class="epsstrip eps-d eps-ml" src="/store/img/pay/footer-mobile-dark.webp" width="1600" height="281" alt="" loading="lazy">
        </div>
        <a class="btn" href="{{ route('shop') }}">{{ __('store.home.all_products') }}<x-ico n="arrow"/></a>
    </div>
</section>

{{-- 4. Bestseller spotlight --}}
@if ($spotlight->count() > 1)
    <section class="spot">
        <div class="wrap">
            <h2 class="c">{{ __('store.home.spot_title') }}</h2>
            <p class="lead c">{{ __('store.home.spot_text') }}</p>
            <div class="stabs" role="tablist">
                @foreach ($spotlight as $i => $p)
                    <button type="button" role="tab" data-spot="{{ $i }}" aria-selected="{{ $i ? 'false' : 'true' }}" @class(['on' => ! $i])>
                        @include('partials.store.thumb', ['src' => Storefront::image($p, 96), 'type' => $p->type, 'w' => 44])
                        <span>{{ Str::limit(t($p->categories->first()?->name) ?: t($p->name), 26) }}</span>
                    </button>
                @endforeach
            </div>
            @foreach ($spotlight as $i => $p)
                @include('partials.store.spotlight', ['p' => $p, 'i' => $i])
            @endforeach
        </div>
    </section>
@endif

{{-- 5. Discovery tabs --}}
@if ($tabs)
    <section class="band">
        <div class="wrap">
            <h2 class="c">{{ __('store.home.tabs_title') }}</h2>
            <p class="lead c">{{ __('store.home.tabs_text') }}</p>
            <div class="ptabs" role="tablist">
                @foreach ($tabs as $key => $tab)
                    <button type="button" role="tab" data-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @class(['on' => $loop->first])><x-ico n="{{ $tab['icon'] }}"/>{{ $tab['label'] }}</button>
                @endforeach
            </div>
            @foreach ($tabs as $key => $tab)
                <div data-tabpanel="{{ $key }}" @unless ($loop->first) hidden @endunless>
                    <div class="grid">
                        @foreach ($tab['products'] as $p)
                            <x-product-card :product="$p"/>
                        @endforeach
                    </div>
                    <div class="c more"><a class="btn out" href="{{ $tab['url'] }}">{{ __('store.home.more') }}<x-ico n="arrow"/></a></div>
                </div>
            @endforeach
        </div>
    </section>
@endif

{{-- 6. Free resources --}}
@if ($free->isNotEmpty())
    <section class="band lav">
        <div class="wrap c">
            <h2>{{ __('store.home.free_title') }}</h2>
            <p class="lead">{{ __('store.home.free_text') }}</p>
            <div class="tools">
                @foreach ($free as $p)
                    <div>
                        <x-ico n="{{ Storefront::categoryIcon($p->categories->first()) }}" class="two"/>
                        <h3>{{ t($p->name) }}</h3>
                        <p>{{ Storefront::excerpt($p->short_description, 110) }}</p>
                        <a class="lk" href="{{ $p->url() }}">{{ __('store.home.free_cta') }}<x-ico n="arrow"/></a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif

{{-- 7. Who buys here / how it works --}}
<section class="band">
    <div class="wrap c">
        <h2>{{ __('store.home.people_title') }}</h2>
        <p class="lead">{{ __('store.home.people_text') }}</p>
        <div class="ttabs" role="tablist">
            <button type="button" role="tab" class="on" data-ttab="ppl" aria-selected="true"><x-ico n="users"/>{{ __('store.home.people_tab') }}</button>
            <button type="button" role="tab" data-ttab="proc" aria-selected="false"><x-ico n="seal"/>{{ __('store.home.process_tab') }}</button>
        </div>
        <div class="ppl" data-tpanel="ppl">
            @foreach (__('store.home.people') as $person)
                <a href="{{ route('search', ['q' => $person['q']]) }}">
                    <img src="/store/img/photos/{{ $person['photo'] }}.webp" alt="" width="480" height="640" loading="lazy" decoding="async">
                    <b>{{ $person['title'] }}</b><span>{{ $person['text'] }}</span>
                </a>
            @endforeach
        </div>
        <div class="proc" data-tpanel="proc" hidden>
            @foreach (__('store.home.process') as $step)
                <div><x-ico n="{{ $step['icon'] }}" class="two"/><b>{{ $step['title'] }}</b><p>{{ $step['text'] }}</p></div>
            @endforeach
        </div>
        <a class="btn out mt" href="{{ route('shop') }}">{{ __('store.home.people_cta') }}<x-ico n="arrow"/></a>
        <p class="tl">{{ __('store.home.trust_label') }}</p>
        <div class="certs">
            @foreach (__('store.home.trust') as $badge)
                <span><x-ico n="{{ $badge['icon'] }}"/>{{ $badge['text'] }}</span>
            @endforeach
        </div>
    </div>
</section>

{{-- 8. Numbers --}}
<section class="band lav">
    <div class="wrap c">
        <h2>{{ __('store.home.stats_title') }}</h2>
        <p class="lead">{{ __('store.home.stats_text') }}</p>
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
@endsection
