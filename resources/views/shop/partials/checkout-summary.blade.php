{{-- Order summary of the checkout page (lines, gift card, totals). Same variables as shop/checkout. --}}
@use('App\Support\Storefront')
<div>
    @foreach ($lines as $line)
        <div class="li">
            @include('partials.store.thumb', ['src' => Storefront::image($line->product, 96), 'type' => $line->product->type, 'w' => 56])
            <span><b>{{ $line->name() }}</b><small>{{ Storefront::typeLabel($line->product) }}@if ($line->quantity > 1) · × {{ bn_digits($line->quantity) }}@endif</small></span>
            <b class="num">{{ $line->total() > 0 ? money($line->total()) : __('store.free') }}</b>
        </div>
    @endforeach
    @php($giftCard ??= null)
    @if ($giftCard)
        <form method="post" action="{{ route('cart.gift-card.remove') }}" class="cpn-on">@csrf @method('delete')
            <span><x-ico n="gift"/> {{ __('checkout.gift_card.label') }}: <b>•••• {{ strtoupper(substr($giftCard->code, -4)) }}</b></span>
            <button type="submit">{{ __('checkout.gift_card.remove') }}</button>
        </form>
    @elseif (feature('gift_cards'))
        <details class="gcbox" @if ($errors->has('gift_card')) open @endif>
            <summary class="lk small"><x-ico n="gift"/> {{ __('checkout.gift_card.label') }}</summary>
            <form method="post" action="{{ route('cart.gift-card') }}" class="cpn">@csrf
                <input class="f" type="text" name="gift_card" value="{{ old('gift_card') }}" placeholder="{{ __('checkout.gift_card.label') }}" aria-label="{{ __('checkout.gift_card.label') }}" autocomplete="off">
                <button class="btn sm" type="submit">{{ __('checkout.gift_card.apply') }}</button>
            </form>
            @error('gift_card')<p class="err small">{{ $message }}</p>@enderror
        </details>
    @endif
    <div class="tot">
        <div><span>{{ __('checkout.subtotal') }}</span><span class="num">{{ money($subtotal) }}</span></div>
        @if ($discount > 0)<div class="dc"><span>@if ($automaticOffer ?? false){{ __('store.flow.offer_applied') }}@else{{ __('checkout.discount') }} ({{ strtoupper($coupon->code) }})@endif</span><span class="num">− {{ money($discount) }}</span></div>@endif
        @if (($giftCardAmount ?? 0) > 0)<div class="dc"><span>{{ __('checkout.gift_card.method') }}</span><span class="num">− {{ money($giftCardAmount) }}</span></div>@endif
        <div class="gt"><span>{{ __('checkout.total') }}</span><span class="num" data-sum-total>{{ $total > 0 ? money($total) : __('store.free') }}</span></div>
    </div>
    <a class="lk small mt-s" style="display:inline-block" href="{{ route('cart') }}">{{ __('store.flow.edit_cart') }}</a>
</div>
