@use('App\Support\Storefront')
{{-- 5. Discovery tabs --}}
@if ($tabs)
    <section class="band">
        <div class="wrap">
            <h2 class="c">{{ $d['heading'] ?? null ?: __('store.home.tabs_title') }}</h2>
            <p class="lead c">{{ $d['text'] ?? null ?: __('store.home.tabs_text') }}</p>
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
