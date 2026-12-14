{{-- Checkout and product page social proof: latest orders, phone and e-mail masked (App\Support\RecentOrders). Five show; the rest open with "More". --}}
@if ($orders)
    <section class="recent" aria-labelledby="recent-h">
        <div class="recent-h">
            <h3 id="recent-h"><x-ico n="receipt"/>{{ __('store.recent.title') }}</h3>
            <span class="muted small">{{ __('store.recent.note') }}</span>
        </div>
        <ul class="recent-l" data-recent>
            @foreach ($orders as $i => $o)
                <li @if ($i >= 5) hidden data-more @endif>
                    <span class="rav" aria-hidden="true">{{ mb_strtoupper(mb_substr($o['name'], 0, 1)) }}</span>
                    <span class="rwho"><b>{{ $o['name'] }}</b>
                        <small>@if ($o['phone']){{ bn_digits($o['phone']) }}@endif @if ($o['phone'] && $o['email'])·@endif {{ $o['email'] }}</small></span>
                    <span class="ritem">{{ $o['item'] ? Str::limit($o['item'], 48) : '' }}</span>
                    <span @class(['rst', 'ok' => $o['status'] === 'completed'])>{{ __('store.recent.'.$o['status']) }}</span>
                    <time class="rat" datetime="{{ $o['at'] }}">{{ bn_digits(\Illuminate\Support\Carbon::parse($o['at'])->locale(app()->getLocale())->diffForHumans()) }}</time>
                </li>
            @endforeach
        </ul>
        @if (count($orders) > 5)
            <button type="button" class="btn sm out recent-more" data-recent-more data-less="{{ __('store.recent.less') }}" aria-expanded="false">
                <span>{{ __('store.recent.more') }}</span><x-ico n="down"/></button>
        @endif
    </section>
@endif
