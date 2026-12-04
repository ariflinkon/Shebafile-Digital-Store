@php
    $nav = \App\Support\Storefront::nav();
    $cats = $nav['categories'];
    $cartCount = app(\App\Services\Checkout\Cart::class)->count();
    $currencies = app(\App\Support\CurrencyManager::class);
    $codes = feature('multi_currency') ? $currencies->activeCodes() : [];
    $customer = auth('web')->user();
    $courseCats = collect($cats)->filter(fn ($c) => count($c['children']))->take(4);
    $bestCourse = collect($cats)->flatMap(fn ($c) => $c['products'])->firstWhere('type', 'course');
    $hasBlog = feature('blog') && Route::has('blog.index');
    $support = setting('general.support_email');
    $whatsapp = setting('general.whatsapp');
    ['title' => $headerTitle, 'items' => $headerMenu] = menu('header');
    $mobileMenu = menu('mobile')['items'] ?: $headerMenu;
@endphp
<header @class(['hdr', 'bare' => $bare ?? false]) id="hdr">
    <div class="hin">
        <button type="button" class="ib m-only" data-mob aria-label="{{ __('store.menu') }}" aria-controls="mob" aria-expanded="false"><x-ico n="menu"/></button>
        <a class="logo" href="{{ route('home') }}" aria-label="{{ t(setting('general.site_name')) }}">
            <img class="lg-l" src="/brand/shebafile-logo.webp" width="640" height="177" alt="ShebaFile">
            <img class="lg-d" src="/brand/shebafile-logo-white.webp" width="653" height="177" alt="ShebaFile">
        </a>
        <nav class="mnav" aria-label="{{ __('store.menu') }}">
            @if ($cats)
                <button type="button" data-mega="cat" aria-expanded="false" aria-controls="mega-cat">{{ __('store.categories') }}<x-ico n="down"/></button>
            @endif
            @if ($courseCats->isNotEmpty())
                <button type="button" data-mega="course" aria-expanded="false" aria-controls="mega-course">{{ __('store.courses') }}<x-ico n="down"/></button>
            @endif
            @if ($nav['software'])
                <button type="button" data-mega="soft" aria-expanded="false" aria-controls="mega-soft">{{ __('store.software') }}<x-ico n="down"/></button>
            @endif
            @if ($nav['sale_count'])
                <a href="{{ route('shop', ['deal' => 1]) }}">{{ __('store.deals') }}<span class="bdg">{{ bn_digits($nav['sale_count']) }}</span></a>
            @endif
            <button type="button" data-mega="guide" aria-expanded="false" aria-controls="mega-guide">{{ __('store.help') }}<x-ico n="down"/></button>
            @if ($hasBlog)<a class="nblog" href="{{ route('blog.index') }}">{{ __('store.blog') }}</a>@endif
            {{-- Admin "header" menu. One short link shows inline; anything more is grouped under one dropdown so the row never overflows. --}}
            @php($single = count($headerMenu) === 1 && empty($headerMenu[0]['children']) && mb_strlen($headerMenu[0]['label']) <= 14 ? $headerMenu[0] : null)
            @if ($single && $single['url'])
                <a href="{{ $single['url'] }}" @if ($single['new_tab']) target="_blank" rel="noopener" @endif>{{ $single['label'] }}@if ($single['badge'])<span class="bdg">{{ $single['badge'] }}</span>@endif</a>
            @elseif ($headerMenu)
                <div class="mdd">
                    <button type="button" aria-haspopup="true">{{ $headerTitle ?: __('store.more') }}<x-ico n="down"/></button>
                    <div class="mddm">
                        @foreach ($headerMenu as $item)
                            @if ($item['url'])<a href="{{ $item['url'] }}" @if ($item['new_tab']) target="_blank" rel="noopener" @endif>@if ($item['icon'])<x-ico n="{{ \App\Support\Storefront::heroIcon($item['icon']) }}" class="two"/>@endif{{ $item['label'] }}@if ($item['badge'])<span class="mbdg">{{ $item['badge'] }}</span>@endif</a>
                            @else<span class="mddh">{{ $item['label'] }}</span>@endif
                            @foreach ($item['children'] as $child)
                                @if ($child['url'])<a class="sub" href="{{ $child['url'] }}" @if ($child['new_tab']) target="_blank" rel="noopener" @endif>@if ($child['icon'])<x-ico n="{{ \App\Support\Storefront::heroIcon($child['icon']) }}" class="two"/>@endif{{ $child['label'] }}@if ($child['badge'])<span class="mbdg">{{ $child['badge'] }}</span>@endif</a>@endif
                            @endforeach
                        @endforeach
                    </div>
                </div>
            @endif
        </nav>

        <form class="hsr" action="{{ route('search') }}" method="get" role="search">
            <x-ico n="search"/>
            <input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" placeholder="{{ __('store.search_placeholder') }}"
                   aria-label="{{ __('store.search') }}" autocomplete="off" data-suggest="{{ route('search.suggest') }}">
            <div class="sug" hidden data-none="{{ __('store.search_none') }}" data-all="{{ __('store.search_all_short') }}"></div>
        </form>

        @if (count($codes) > 1)
            <div class="dd cur">
                <button type="button" data-dd aria-expanded="false" aria-haspopup="true" aria-label="{{ __('store.currency') }}">{{ $currencies->get(current_currency())['symbol'] ?? '' }} {{ current_currency() }}<x-ico n="down"/></button>
                <div class="ddm" hidden>
                    @foreach ($codes as $code)
                        <a href="{{ route('preferences.currency', $code) }}" rel="nofollow" @class(['on' => $code === current_currency()])><span>{{ t($currencies->get($code)['name']) }}</span><b>{{ $currencies->get($code)['symbol'] }} {{ $code }}</b></a>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="dd lng">
            <button type="button" data-dd aria-expanded="false" aria-haspopup="true" aria-label="{{ __('store.language') }}"><x-ico n="globe" class="m-hide"/>{{ config('shebafile.locales.'.app()->getLocale().'.native') }}<x-ico n="down"/></button>
            <div class="ddm" hidden>
                @foreach (config('shebafile.locales') as $code => $meta)
                    <a href="{{ route('preferences.locale', $code) }}" hreflang="{{ $meta['hreflang'] }}" rel="nofollow" @class(['on' => $code === app()->getLocale()])>{{ $meta['native'] }}@if ($code === app()->getLocale())<x-ico n="tick"/>@endif</a>
                @endforeach
            </div>
        </div>
        <button type="button" class="ib thm" data-theme-toggle aria-label="{{ __('store.theme.toggle') }}" title="{{ __('store.theme.toggle') }}"><x-ico n="moon" class="t-moon"/><x-ico n="sun" class="t-sun"/></button>
        <a class="ib" href="{{ route('cart') }}" aria-label="{{ __('store.cart') }}"><x-ico n="cart"/><span class="bdg" @if (! $cartCount) hidden @endif>{{ bn_digits($cartCount) }}</span></a>
        @if ($customer)
            <a class="btn sm lgn" href="{{ route('account.dashboard') }}"><x-ico n="user"/>{{ __('store.account') }}</a>
        @else
            <a class="btn sm lgn" href="{{ route('login') }}"><x-ico n="user"/>{{ __('store.login') }}</a>
        @endif
    </div>

    {{-- Mega menus --}}
    @if ($cats)
        <div class="mega" id="mega-cat" hidden>
            <div class="megain m-cat">
                <div class="mlist" role="tablist">
                    @foreach (array_slice($cats, 0, 9) as $i => $cat)
                        <a href="{{ route('category.show', $cat['slug']) }}" data-mcat="{{ $i }}" @class(['on' => $i === 0])>
                            <x-ico n="{{ $cat['icon'] }}" class="two"/>{{ t($cat['name']) }}<small>{{ bn_digits($cat['count']) }}</small></a>
                    @endforeach
                    <a href="{{ route('shop') }}" class="mall">{{ __('store.all_categories') }}<x-ico n="arrow"/></a>
                </div>
                @foreach (array_slice($cats, 0, 9) as $i => $cat)
                    <div class="mpanel" data-mpanel="{{ $i }}" @if ($i) hidden @endif>
                        <div class="mh">{{ __('store.popular_in', ['name' => t($cat['name'])]) }}</div>
                        <div class="mprods">
                            @foreach ($cat['products'] as $p)
                                <a href="{{ route('product.show', $p['slug']) }}">
                                    @include('partials.store.thumb', ['src' => \App\Support\Thumbnails::url($p['path'], 240), 'type' => $p['type'], 'w' => 62])
                                    <span><b>{{ t($p['name']) }}</b><span>{{ $p['price'] > 0 ? money($p['price']) : __('store.free') }}</span></span></a>
                            @endforeach
                        </div>
                        @if ($cat['children'])
                            <div class="mchips">
                                @foreach (array_slice($cat['children'], 0, 8) as $child)
                                    <a href="{{ route('category.show', $child['slug']) }}">{{ t($child['name']) }}</a>
                                @endforeach
                            </div>
                        @endif
                        <a class="lk" href="{{ route('category.show', $cat['slug']) }}">{{ __('store.view_category') }}<x-ico n="arrow"/></a>
                    </div>
                @endforeach
                @include('partials.store.promo', ['p' => $nav['deal'] ?? $cats[0]['products'][0] ?? null, 'label' => __('store.deal_label')])
            </div>
        </div>
    @endif

    @if ($courseCats->isNotEmpty())
        <div class="mega" id="mega-course" hidden>
            <div class="megain m-cols">
                @foreach ($courseCats as $cat)
                    <div class="mcol">
                        <h4><x-ico n="{{ $cat['icon'] }}" class="two"/><a href="{{ route('category.show', $cat['slug']) }}">{{ t($cat['name']) }}</a></h4>
                        @foreach (array_slice($cat['children'], 0, 6) as $child)
                            <a href="{{ route('category.show', $child['slug']) }}">{{ t($child['name']) }}</a>
                        @endforeach
                    </div>
                @endforeach
                @for ($i = $courseCats->count(); $i < 4; $i++)<div></div>@endfor
                @include('partials.store.promo', ['p' => $bestCourse, 'label' => __('store.types.course')])
                <div class="mfoot"><span><x-ico n="inf"/>{{ __('store.mega_note') }}</span><a class="lk" href="{{ route('shop', ['type' => 'course']) }}">{{ __('store.view_all') }}<x-ico n="arrow"/></a></div>
            </div>
        </div>
    @endif

    @if ($nav['software'])
        <div class="mega" id="mega-soft" hidden>
            <div class="megain m-soft">
                @foreach ($nav['software'] as $p)
                    <a class="stile" href="{{ route('product.show', $p['slug']) }}">
                        @include('partials.store.thumb', ['src' => \App\Support\Thumbnails::url($p['path'], 480), 'type' => $p['type'], 'w' => 240])
                        <div><b>{{ t($p['name']) }}</b><span>{{ $p['price'] > 0 ? money($p['price']) : __('store.free') }}</span></div></a>
                @endforeach
                <div class="mfoot"><span><x-ico n="key"/>{{ __('store.product.includes.license') }}</span><a class="lk" href="{{ route('shop', ['type' => 'software']) }}">{{ __('store.all_software') }}<x-ico n="arrow"/></a></div>
            </div>
        </div>
    @endif

    <div class="mega" id="mega-guide" hidden>
        <div class="megain m-guide">
            <div>
                <div class="mh">{{ __('store.help') }}</div>
                @foreach ([
                    ['dl', 'account.downloads', 'footer.downloads', 'account.dashboard.downloads'],
                    ['cap', 'account.courses', 'footer.courses', 'account.dashboard.courses'],
                    ['key', 'account.licenses', 'footer.licenses', 'account.dashboard.licenses'],
                    ['receipt', 'account.orders', 'footer.orders', 'account.dashboard.orders'],
                ] as [$icon, $route, $label])
                    <a class="glink" href="{{ route($route) }}"><x-ico n="{{ $icon }}" class="two"/><span><b>{{ __('store.'.$label) }}</b></span></a>
                @endforeach
            </div>
            <div>
                <div class="mh">{{ __('store.product.faq') }}</div>
                @foreach (__('store.product.faqs') as $faq)
                    <details class="q sm"><summary>{{ $faq['q'] }}<x-ico n="down"/></summary><p>{{ $faq['a'] }}</p></details>
                @endforeach
            </div>
            <div class="sup">
                <b>{{ __('store.footer.contact') }}</b>
                @if (feature('knowledge_base') && Route::has('help.index'))<a class="lk" href="{{ route('help.index') }}"><x-ico n="book"/>{{ __('content.help.title') }}</a>@endif
                @if (Route::has('support.create'))<a class="lk" href="{{ route('support.create') }}"><x-ico n="chat"/>{{ __('content.help.contact') }}</a>@endif
                @if ($support)<a class="lk" href="mailto:{{ $support }}"><x-ico n="mail"/>{{ $support }}</a>@endif
                @if ($whatsapp)<a class="lk" href="https://wa.me/{{ preg_replace('/\D+/', '', $whatsapp) }}" rel="noopener" target="_blank"><x-ico n="wa"/>{{ bn_digits($whatsapp) }}</a>@endif
                <img src="/store/img/photos/support.webp" alt="" width="1000" height="666" loading="lazy">
            </div>
        </div>
    </div>
</header>

{{-- Mobile drawer --}}
<div class="mob" id="mob" aria-label="{{ __('store.menu') }}" hidden>
    <div class="row" style="justify-content:space-between">
        <a class="logo" href="{{ route('home') }}"><img class="lg-l" src="/brand/shebafile-logo.webp" width="640" height="177" alt="ShebaFile"><img class="lg-d" src="/brand/shebafile-logo-white.webp" width="653" height="177" alt="ShebaFile"></a>
        <button type="button" class="ib" data-mob-close aria-label="{{ __('store.close') }}"><x-ico n="x"/></button>
    </div>
    <form class="msr" action="{{ route('search') }}" method="get" role="search"><x-ico n="search"/><input type="search" name="q" placeholder="{{ __('store.search_placeholder') }}" aria-label="{{ __('store.search') }}"></form>
    @if ($cats)
        <details open><summary>{{ __('store.categories') }}<x-ico n="down"/></summary>
            @foreach ($cats as $cat)
                <a href="{{ route('category.show', $cat['slug']) }}"><x-ico n="{{ $cat['icon'] }}" class="two"/>{{ t($cat['name']) }}<small>{{ bn_digits($cat['count']) }}</small></a>
            @endforeach
        </details>
    @endif
    @if ($nav['sale_count'])
        <a href="{{ route('shop', ['deal' => 1]) }}">{{ __('store.todays_deals') }}<span class="bdg">{{ bn_digits($nav['sale_count']) }}</span></a>
    @endif
    @if ($hasBlog)<a href="{{ route('blog.index') }}">{{ __('store.blog') }}</a>@endif
    @foreach ($mobileMenu as $item)
        @if (! empty($item['children']))
            <details><summary>{{ $item['label'] }}<x-ico n="down"/></summary>
                @foreach ($item['children'] as $child)
                    @if ($child['url'])<a href="{{ $child['url'] }}" @if ($child['new_tab']) target="_blank" rel="noopener" @endif>@if ($child['icon'])<x-ico n="{{ \App\Support\Storefront::heroIcon($child['icon']) }}" class="two"/>@endif{{ $child['label'] }}</a>@endif
                @endforeach
            </details>
        @elseif ($item['url'])
            <a href="{{ $item['url'] }}" @if ($item['new_tab']) target="_blank" rel="noopener" @endif>{{ $item['label'] }}@if ($item['badge'])<span class="bdg">{{ $item['badge'] }}</span>@endif</a>
        @endif
    @endforeach
    <a href="{{ $customer ? route('account.dashboard') : route('login') }}"><x-ico n="user"/>{{ $customer ? __('store.account') : __('store.login') }}</a>
    <button type="button" class="mob-thm" data-theme-toggle><x-ico n="moon" class="t-moon"/><x-ico n="sun" class="t-sun"/><span class="t-moon">{{ __('store.theme.dark') }}</span><span class="t-sun">{{ __('store.theme.light') }}</span></button>
    <div class="mob-pref">
        @foreach (config('shebafile.locales') as $code => $meta)
            <a href="{{ route('preferences.locale', $code) }}" rel="nofollow" @class(['on' => $code === app()->getLocale()])>{{ $meta['native'] }}</a>
        @endforeach
        @if (count($codes) > 1)
            @foreach ($codes as $code)
                <a href="{{ route('preferences.currency', $code) }}" rel="nofollow" @class(['on' => $code === current_currency()])>{{ $code }}</a>
            @endforeach
        @endif
    </div>
</div>
<div class="scrim" data-scrim hidden></div>
