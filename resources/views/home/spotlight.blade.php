@use('App\Support\Storefront')
{{-- 4. Bestseller spotlight --}}
@if ($spotlight->count() > 1)
    <section class="spot">
        <div class="wrap">
            <h2 class="c">{{ $d['heading'] ?? null ?: __('store.home.spot_title') }}</h2>
            <p class="lead c">{{ $d['text'] ?? null ?: __('store.home.spot_text') }}</p>
            <div class="stabs" role="tablist">
                @foreach ($spotlight as $i => $p)
                    <button type="button" role="tab" data-spot="{{ $i }}" aria-selected="{{ $i ? 'false' : 'true' }}" @class(['on' => ! $i])>
                        @php($ico = $p->categories->first() ? Storefront::categoryIcon($p->categories->first()) : 'grid')
                        <span class="sti"><x-ico n="{{ $ico !== 'grid' ? $ico : Storefront::typeIcon($p) }}"/></span>
                        <span class="stl">{{ Str::limit(t($p->categories->first()?->name) ?: t($p->name), 26) }}</span>
                    </button>
                @endforeach
            </div>
            @foreach ($spotlight as $i => $p)
                @include('partials.store.spotlight', ['p' => $p, 'i' => $i])
            @endforeach
        </div>
    </section>
@endif
