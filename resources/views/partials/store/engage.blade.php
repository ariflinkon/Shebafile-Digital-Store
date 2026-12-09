{{-- Marketing popups (Admin → Marketing → Popups) and the "someone just bought" toast. Hidden until store.js decides. --}}
@php($popupList = popups())
@foreach ($popupList as $pop)
    @php($cfg = \Illuminate\Support\Arr::only($pop, ['id', 'kind', 'trigger', 'trigger_value', 'new_visitors_only', 'frequency_days', 'storage_key', 'track_url']))
    @if ($pop['kind'] === 'bar')
        <div class="pbar" hidden data-popup='@json($cfg)' role="region" aria-label="{{ $pop['title'] ?: __('store.engage.offer') }}">
            <div class="pbin">
                <x-ico n="sparkle" class="two"/>
                <p>@if ($pop['title'])<b>{{ $pop['title'] }}</b> @endif{{ $pop['body'] }}</p>
                @if ($pop['coupon_code'])<button type="button" class="pcode" data-copy="{{ $pop['coupon_code'] }}" data-done="{{ __('store.copied') }}" data-pop-click><span>{{ $pop['coupon_code'] }}</span><x-ico n="copy"/></button>@endif
                @if ($pop['button_url'] && $pop['button_label'])<a class="btn sm" href="{{ $pop['button_url'] }}" data-pop-click>{{ $pop['button_label'] }}</a>@endif
                <button type="button" class="ib" data-pop-close aria-label="{{ __('store.close') }}"><x-ico n="x"/></button>
            </div>
        </div>
    @else
        <div @class(['pop', 'pop-modal' => $pop['kind'] === 'modal', 'pop-slide' => $pop['kind'] === 'slide_in', 'has-img' => $pop['image']]) hidden data-popup='@json($cfg)'
             role="dialog" aria-modal="{{ $pop['kind'] === 'modal' ? 'true' : 'false' }}" aria-labelledby="pop-t-{{ $pop['id'] }}" tabindex="-1">
            <div class="pbox">
                <button type="button" class="ib pcls" data-pop-close aria-label="{{ __('store.close') }}"><x-ico n="x"/></button>
                @if ($pop['image'])<img class="pimg" src="{{ $pop['image'] }}" alt="" width="480" height="320" loading="lazy" decoding="async">@endif
                <div class="pbd">
                    <h2 id="pop-t-{{ $pop['id'] }}">{{ $pop['title'] }}</h2>
                    @if ($pop['body'])<p>{!! nl2br(e($pop['body'])) !!}</p>@endif
                    @if ($pop['coupon_code'])
                        <div class="pcpn"><small>{{ __('store.engage.use_code') }}</small>
                            <button type="button" class="pcode" data-copy="{{ $pop['coupon_code'] }}" data-done="{{ __('store.copied') }}" data-pop-click><span>{{ $pop['coupon_code'] }}</span><x-ico n="copy"/></button>
                        </div>
                    @endif
                    @if ($pop['collect_email'] && $pop['subscribe_url'])
                        <form class="pform" method="post" action="{{ $pop['subscribe_url'] }}" data-ajax data-pop-signup>
                            @csrf
                            <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
                            <input class="f" type="email" name="email" required maxlength="191" autocomplete="email" placeholder="{{ __('store.engage.email') }}" aria-label="{{ __('store.engage.email') }}">
                            <button class="btn" type="submit">{{ $pop['button_label'] ?: __('store.engage.subscribe') }}</button>
                            <output class="msg" aria-live="polite"></output>
                        </form>
                    @elseif ($pop['button_url'] && $pop['button_label'])
                        <a class="btn wide" href="{{ $pop['button_url'] }}" data-pop-click>{{ $pop['button_label'] }}</a>
                    @endif
                    <button type="button" class="pno" data-pop-close>{{ __('store.engage.no_thanks') }}</button>
                </div>
            </div>
        </div>
    @endif
@endforeach

@if (feature('social_proof'))
    <div class="sptoast" hidden data-social-proof="{{ route('social-proof') }}" data-page="{{ request()->route()?->getName() }}" data-from="{{ __('store.engage.from') }}" role="status" aria-live="polite">
        <a class="spin" href="#" data-sp-link>
            <span class="spimg" data-sp-img><x-ico n="cart" class="two"/></span>
            <span class="sptx"><b data-sp-who></b> <span>{{ __('store.engage.bought') }}</span> <strong data-sp-what></strong><small><x-ico n="check"/><span data-sp-ago></span> · {{ __('store.engage.verified') }}</small></span>
        </a>
        <button type="button" class="ib" data-sp-close aria-label="{{ __('store.close') }}"><x-ico n="x"/></button>
    </div>
@endif
