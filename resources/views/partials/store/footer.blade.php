{{-- Storefront footer. Columns 1–3 use the admin menus footer_1/2/3 when set (Admin → Menus), otherwise sensible defaults.
     Pages marked "Link in: footer" arrive in footer_3, "legal" in footer_bottom. --}}
@php
    $nav = \App\Support\Storefront::nav();
    $support = setting('general.support_email');
    $whatsapp = setting('general.whatsapp');
    $phone = setting('general.support_phone');
    $terms = setting('checkout.terms_page_url');
    $hasHelp = feature('knowledge_base') && Route::has('help.index');
    [$m1, $m2, $m3, $mb] = [menu('footer_1'), menu('footer_2'), menu('footer_3'), menu('footer_bottom')];
    $social = array_filter((array) setting('general.social', []));
    $socialIcons = ['facebook' => 'fb', 'youtube' => 'yt', 'instagram' => 'ig', 'linkedin' => 'li', 'tiktok' => 'tt', 'telegram' => 'tg', 'x' => 'xx'];
@endphp
<footer class="ft">
    <div class="wrap">
        <div class="ftg">
            {{-- Link groups: open columns on larger screens, folding sections on phones (store.js). --}}
            <details class="fg fg-p" open>
                <summary><h4>{{ $m1['title'] ?: __('store.footer.products') }}</h4><x-ico n="down"/></summary>
                <ul>
                    @if ($m1['items'])
                        @include('partials.store.footer-links', ['items' => $m1['items']])
                    @else
                        @foreach (array_slice($nav['categories'], 0, 6) as $cat)
                            <li><a href="{{ route('category.show', $cat['slug']) }}"><x-ico n="right"/>{{ t($cat['name']) }}</a></li>
                        @endforeach
                        <li><a href="{{ route('shop') }}"><x-ico n="right"/>{{ __('store.shop.title') }}</a></li>
                        @if ($nav['sale_count'])<li><a href="{{ route('shop', ['deal' => 1]) }}"><x-ico n="right"/>{{ __('store.todays_deals') }}</a></li>@endif
                        <li><a href="{{ route('tools.index') }}"><x-ico n="right"/>{{ __('store.tools.menu') }}</a></li>
                    @endif
                </ul>
            </details>
            <details class="fg fg-s" open>
                <summary><h4>{{ $m2['title'] ?: __('store.footer.support') }}</h4><x-ico n="down"/></summary>
                <ul>
                    @if ($m2['items'])
                        @include('partials.store.footer-links', ['items' => $m2['items']])
                    @else
                        <li><a href="{{ route('account.downloads') }}"><x-ico n="right"/>{{ __('store.footer.downloads') }}</a></li>
                        <li><a href="{{ route('account.orders') }}"><x-ico n="right"/>{{ __('store.footer.orders') }}</a></li>
                        @if ($hasHelp)<li><a href="{{ route('help.index') }}"><x-ico n="right"/>{{ __('content.help.title') }}</a></li>@endif
                        @if (Route::has('support.create'))<li><a href="{{ route('support.create') }}"><x-ico n="right"/>{{ __('content.help.contact') }}</a></li>
                        @elseif ($support)<li><a href="mailto:{{ $support }}"><x-ico n="right"/>{{ __('store.footer.contact') }}</a></li>@endif
                        @if (feature('blog') && Route::has('blog.index'))<li><a href="{{ route('blog.index') }}"><x-ico n="right"/>{{ __('content.blog.title') }}</a></li>@endif
                    @endif
                </ul>
            </details>
            <details class="fg fg-a" open>
                <summary><h4>{{ $m3['title'] ?: __('store.footer.account') }}</h4><x-ico n="down"/></summary>
                <ul>
                    @auth('web')
                        <li><a href="{{ route('account.dashboard') }}"><x-ico n="right"/>{{ __('store.account') }}</a></li>
                        <li><a href="{{ route('account.profile') }}"><x-ico n="right"/>{{ __('account.dashboard.profile') }}</a></li>
                    @else
                        <li><a href="{{ route('login') }}"><x-ico n="right"/>{{ __('store.login') }}</a></li>
                        <li><a href="{{ route('register') }}"><x-ico n="right"/>{{ __('store.footer.register') }}</a></li>
                    @endauth
                    <li><a href="{{ route('cart') }}"><x-ico n="right"/>{{ __('store.cart') }}</a></li>
                    @include('partials.store.footer-links', ['items' => $m3['items']])
                    @if ($terms && ! $mb['items'])<li><a href="{{ $terms }}"><x-ico n="right"/>{{ __('store.footer.terms') }}</a></li>@endif
                </ul>
            </details>
            @php($footerTools = \App\Services\Tools\ToolService::featured())
            @if ($footerTools)
                {{-- Tools: always open; on phones a card of icon tiles. --}}
                <div class="fg-t ftools">
                    <h4>{{ __('tools.footer') }}</h4>
                    <ul>
                        @foreach ($footerTools as $ft)
                            <li><a href="{{ route('tools.show', $ft['slug']) }}"><x-ico n="right" class="fta"/><span class="fti">@include('partials.store.tool-icon', ['card' => $ft])</span><span>{{ t($ft['name']) }}</span></a></li>
                        @endforeach
                    </ul>
                    <a class="fall" href="{{ route('tools.index') }}"><x-ico n="right"/>{{ __('tools.footer_all') }}</a>
                </div>
            @endif
            <div class="fbrand">
                <a class="flogo" href="{{ route('home') }}"><img src="/brand/shebafile-logo-white.webp" width="653" height="177" alt="ShebaFile" loading="lazy"></a>
                <p class="fnote">{{ __('store.footer.newsletter') }}</p>
                <form class="nl" method="post" action="{{ route('newsletter.subscribe') }}" data-ajax>
                    @csrf
                    <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
                    <input class="f" type="email" name="email" required placeholder="{{ __('store.footer.email_placeholder') }}" aria-label="{{ __('store.footer.email_placeholder') }}" autocomplete="email">
                    <button class="btn" type="submit">{{ __('store.footer.subscribe') }}</button>
                    <output class="msg" aria-live="polite"></output>
                </form>
                @if ($social || $whatsapp || $support)
                    <h4 class="fh">{{ __('store.footer.follow') }}</h4>
                    <div class="soc">
                        @foreach ($socialIcons as $key => $icon)
                            @if (! empty($social[$key]))<a href="{{ $social[$key] }}" rel="noopener me" target="_blank" aria-label="{{ ucfirst($key) }}"><x-ico n="{{ $icon }}"/></a>@endif
                        @endforeach
                        @if ($whatsapp)<a href="https://wa.me/{{ preg_replace('/\D+/', '', $whatsapp) }}" rel="noopener" target="_blank" aria-label="WhatsApp"><x-ico n="wa"/></a>@endif
                        @if ($support)<a href="mailto:{{ $support }}" aria-label="E-mail"><x-ico n="mail"/></a>@endif
                    </div>
                @endif
                @if ($support)<p class="fmail">{{ $support }}@if ($phone) · {{ bn_digits($phone) }}@endif</p>@endif
            </div>
        </div>
        <div class="epsf">
            <img class="eps-dl" src="/store/img/pay/footer-desktop-dark.webp" width="2800" height="144" alt="EPS: bKash, Nagad, Rocket, Visa, Mastercard" loading="lazy">
            <img class="eps-ml" src="/store/img/pay/footer-mobile-dark.webp" width="1600" height="281" alt="EPS: bKash, Nagad, Rocket, Visa, Mastercard" loading="lazy">
        </div>
        <div class="bot">
            <span>&copy;{{ bn_digits(date('Y')) }} ShebaFile.com. {{ __('store.footer.rights') }}</span>
            @if ($mb['items'])
                <nav class="legal" aria-label="{{ $mb['title'] ?: __('store.footer.legal') }}">
                    @foreach ($mb['items'] as $item)
                        @if ($item['url'])<a href="{{ $item['url'] }}" @if ($item['new_tab']) target="_blank" rel="noopener" @endif>{{ $item['label'] }}</a>@endif
                    @endforeach
                </nav>
            @endif
            <span>{{ t(setting('general.footer_location')) ?: (t(setting('general.address')) ?: __('store.footer.location')) }}</span>
        </div>
    </div>
</footer>
