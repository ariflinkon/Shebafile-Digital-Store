@use('App\Support\Storefront')
{{-- 7. Who buys here / how it works --}}
<section class="band">
    <div class="wrap c">
        <h2>{{ $d['heading'] ?? null ?: __('store.home.people_title') }}</h2>
        <p class="lead">{{ $d['text'] ?? null ?: __('store.home.people_text') }}</p>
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
