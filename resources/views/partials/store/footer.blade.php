@php
    $nav = \App\Support\Storefront::nav();
    $support = setting('general.support_email');
    $whatsapp = setting('general.whatsapp');
    $phone = setting('general.support_phone');
    $terms = setting('checkout.terms_page_url');
    $pages = \App\Support\Storefront::pages();
    $hasHelp = feature('knowledge_base') && Route::has('help.index');
@endphp
<footer class="ft">
    <div class="wrap">
        <div class="ftg">
            <div>
                <h4>{{ __('store.footer.products') }}</h4>
                <ul>
                    @foreach (array_slice($nav['categories'], 0, 6) as $cat)
                        <li><a href="{{ route('category.show', $cat['slug']) }}"><x-ico n="right"/>{{ t($cat['name']) }}</a></li>
                    @endforeach
                    <li><a href="{{ route('shop') }}"><x-ico n="right"/>{{ __('store.shop.title') }}</a></li>
                    @if ($nav['sale_count'])<li><a href="{{ route('shop', ['deal' => 1]) }}"><x-ico n="right"/>{{ __('store.todays_deals') }}</a></li>@endif
                </ul>
            </div>
            <div>
                <h4>{{ __('store.footer.support') }}</h4>
                <ul>
                    <li><a href="{{ route('account.downloads') }}"><x-ico n="right"/>{{ __('store.footer.downloads') }}</a></li>
                    <li><a href="{{ route('account.orders') }}"><x-ico n="right"/>{{ __('store.footer.orders') }}</a></li>
                    <li><a href="{{ route('account.courses') }}"><x-ico n="right"/>{{ __('store.footer.courses') }}</a></li>
                    <li><a href="{{ route('account.licenses') }}"><x-ico n="right"/>{{ __('store.footer.licenses') }}</a></li>
                    @if ($hasHelp)<li><a href="{{ route('help.index') }}"><x-ico n="right"/>{{ __('content.help.title') }}</a></li>@endif
                    @if (Route::has('support.create'))<li><a href="{{ route('support.create') }}"><x-ico n="right"/>{{ __('content.help.contact') }}</a></li>
                    @elseif ($support)<li><a href="mailto:{{ $support }}"><x-ico n="right"/>{{ __('store.footer.contact') }}</a></li>@endif
                    @if (feature('blog') && Route::has('blog.index'))<li><a href="{{ route('blog.index') }}"><x-ico n="right"/>{{ __('content.blog.title') }}</a></li>@endif
                    @foreach ($pages['footer'] ?? [] as $page)
                        <li><a href="{{ $page['url'] }}"><x-ico n="right"/>{{ $page['title'] }}</a></li>
                    @endforeach
                </ul>
            </div>
            <div>
                <h4>{{ __('store.footer.account') }}</h4>
                <ul>
                    @auth('web')
                        <li><a href="{{ route('account.dashboard') }}"><x-ico n="right"/>{{ __('store.account') }}</a></li>
                        <li><a href="{{ route('account.profile') }}"><x-ico n="right"/>{{ __('account.dashboard.profile') }}</a></li>
                    @else
                        <li><a href="{{ route('login') }}"><x-ico n="right"/>{{ __('store.login') }}</a></li>
                        <li><a href="{{ route('register') }}"><x-ico n="right"/>{{ __('store.footer.register') }}</a></li>
                        <li><a href="{{ route('password.request') }}"><x-ico n="right"/>{{ __('store.footer.reset') }}</a></li>
                    @endauth
                    <li><a href="{{ route('cart') }}"><x-ico n="right"/>{{ __('store.cart') }}</a></li>
                    @if ($terms)<li><a href="{{ $terms }}"><x-ico n="right"/>{{ __('store.footer.terms') }}</a></li>@endif
                </ul>
            </div>
            <div>
                <a class="flogo" href="{{ route('home') }}"><img src="/brand/shebafile-logo-white.webp" width="653" height="177" alt="ShebaFile" loading="lazy"></a>
                <p class="fnote">{{ __('store.footer.newsletter') }}</p>
                <form class="nl" method="post" action="{{ route('newsletter.subscribe') }}" data-ajax>
                    @csrf
                    <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
                    <input class="f" type="email" name="email" required placeholder="{{ __('store.footer.email_placeholder') }}" aria-label="{{ __('store.footer.email_placeholder') }}" autocomplete="email">
                    <button class="btn" type="submit">{{ __('store.footer.subscribe') }}</button>
                    <output class="msg" aria-live="polite"></output>
                </form>
                @if ($whatsapp || $support || $phone)
                    <h4 class="fh">{{ __('store.footer.follow') }}</h4>
                    <div class="soc">
                        @if ($whatsapp)<a href="https://wa.me/{{ preg_replace('/\D+/', '', $whatsapp) }}" rel="noopener" target="_blank" aria-label="WhatsApp"><x-ico n="wa"/></a>@endif
                        @if ($support)<a href="mailto:{{ $support }}" aria-label="E-mail"><x-ico n="mail"/></a>@endif
                    </div>
                    @if ($support)<p class="fmail">{{ $support }}@if ($phone) · {{ bn_digits($phone) }}@endif</p>@endif
                @endif
            </div>
        </div>
        <div class="epsf">
            <img class="eps-dl" src="/store/img/pay/footer-desktop-dark.webp" width="2800" height="144" alt="EPS: bKash, Nagad, Rocket, Visa, Mastercard" loading="lazy">
            <img class="eps-ml" src="/store/img/pay/footer-mobile-dark.webp" width="1600" height="281" alt="EPS: bKash, Nagad, Rocket, Visa, Mastercard" loading="lazy">
        </div>
        <div class="bot">
            <span>&copy;{{ bn_digits(date('Y')) }} ShebaFile.com. {{ __('store.footer.rights') }}</span>
            @if (! empty($pages['legal']))
                <nav class="legal" aria-label="{{ __('store.footer.legal') }}">@foreach ($pages['legal'] as $page)<a href="{{ $page['url'] }}">{{ $page['title'] }}</a>@endforeach</nav>
            @endif
            <span>{{ setting('general.address') ? t(setting('general.address')) : __('store.footer.location') }}</span>
        </div>
    </div>
</footer>
