@use('App\Support\Storefront')
{{-- 3. Why buy here --}}
<section class="band lav">
    <div class="wrap c">
        <h2>{{ $d['heading'] ?? null ?: __('store.home.why_title') }}</h2>
        @if (filled($d['text'] ?? null))<p class="lead">{{ $d['text'] }}</p>@endif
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
