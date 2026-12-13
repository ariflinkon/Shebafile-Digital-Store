@use('App\Support\Storefront')
{{-- 1. Hero: product-type stepper and a browser window showing a real product --}}
<section class="hero dots" data-hero>
    <div class="wrap hgrid">
        <div>
            <h1>{{ $d['heading'] ?? null ?: (t(setting('store.hero_title')) ?: __('store.home.hero_title')) }}</h1>
            <p class="sub">{{ $d['text'] ?? null ?: (t(setting('store.hero_text')) ?: __('store.home.hero_text')) }}</p>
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
                        <span class="wbar" aria-hidden="true"><i></i><i></i><i></i><span>{{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'shebafile.com' }}/{{ $p['slug'] }}</span></span>
                        <span class="wbody">
                            @include('partials.store.thumb', ['src' => \App\Support\Thumbnails::url($p['path'], 720), 'type' => $p['type'], 'w' => 480, 'eager' => ! $i, 'alt' => t($p['name']), 'ratio' => $p['ratio'] ?? '10:7'])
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
