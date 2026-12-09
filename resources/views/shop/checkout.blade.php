{{-- Checkout (CheckoutController::show): $lines, $bumps (CartLine), $coupon, $subtotal, $discount, $total, $gateway, $user, $checkoutToken. --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@section('title', __('checkout.checkout'))
@section('noindex', '1')

@section('content')
<section class="band coband">
    <div class="wrap">
        @include('partials.store.steps', ['step' => 2])
        <div class="co">
            <form method="post" action="{{ route('checkout.store') }}" id="checkout-form" data-once data-capture="{{ route('checkout.capture') }}">
                @csrf
                <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
                @include('partials.errors')

                <div class="pnl">
                    <h3><i>{{ bn_digits(1) }}</i>{{ __('store.flow.contact') }}</h3>
                    <div>
                        <div class="g2">
                            <div class="fld"><label class="l" for="name">{{ __('checkout.name') }} <i>*</i></label><input class="f" type="text" id="name" name="name" value="{{ old('name', $user?->name) }}" required maxlength="120" autocomplete="name"></div>
                            <div class="fld"><label class="l" for="email">{{ __('checkout.email') }} <i>*</i></label><input class="f" type="email" id="email" name="email" value="{{ old('email', $user?->email) }}" required maxlength="191" autocomplete="email" @if ($user) readonly @endif></div>
                        </div>
                        @php($phoneRequired = setting('checkout.require_phone', true))
                        <div class="fld"><label class="l" for="phone">{{ $phoneRequired ? __('checkout.phone') : __('store.product.phone_optional') }} @if ($phoneRequired)<i>*</i>@endif</label><input class="f" type="tel" id="phone" name="phone" value="{{ old('phone', $user?->phone) }}" @if ($phoneRequired) required @endif maxlength="20" autocomplete="tel" inputmode="tel" placeholder="01XXXXXXXXX"></div>
                        @if (feature('social_proof') && setting('social_proof.show_place', true))
                            <div class="fld"><label class="l" for="district">{{ __('checkout.district') }}</label><input class="f" id="district" name="district" value="{{ old('district') }}" maxlength="60" autocomplete="address-level2"></div>
                        @endif
                        <label class="ck sm"><input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent'))>{{ __('checkout.marketing_consent') }}</label>
                        <p class="muted small mt-s">{{ __('checkout.email_hint') }}
                            @guest('web') {{ __('store.flow.account_note') }} {{ __('checkout.have_account') }} <a class="lk" href="{{ route('login') }}">{{ __('store.login') }}</a>@endguest
                        </p>
                    </div>
                </div>

                <div class="pnl">
                    <h3><i>{{ bn_digits(2) }}</i>{{ __('store.flow.payment') }}</h3>
                    <div>
                        @if ($total <= 0)
                            <p class="muted">{{ __('checkout.free') }}</p>
                        @elseif ($gateway)
                            <label class="epsopt"><input type="radio" checked readonly><img src="/store/img/pay/checkout-pay-with.webp" alt="{{ $gateway->title() }}: bKash, Nagad, Rocket, Visa, Mastercard" width="1600" height="276"></label>
                            <p class="muted small mt-s">{{ __('store.flow.payment_note') }}</p>
                        @else
                            <div class="alert">{{ __('checkout.no_gateway') }}</div>
                        @endif
                    </div>
                </div>

                @foreach ($bumps as $bump)
                    <div class="bump">
                        <label class="ck"><input type="checkbox" name="bumps[]" value="{{ $bump->product->id }}" data-bump-price="{{ $bump->unitPrice }}" @checked(in_array($bump->product->id, old('bumps', [])))>{{ __('store.product.bump_title', ['price' => money($bump->unitPrice)]) }}: {{ t($bump->product->name) }}</label>
                        @if ($bump->unitPrice < $bump->product->price())<p>{{ __('store.product.bump_note', ['price' => money($bump->product->price())]) }}</p>@endif
                    </div>
                @endforeach

                @if ($terms = setting('checkout.terms_page_url'))
                    <label class="ck" style="margin-bottom:16px"><input type="checkbox" name="terms" value="1" required><a class="lk" href="{{ $terms }}" target="_blank" rel="noopener">{{ __('checkout.terms') }}</a></label>
                @endif

                @if ($total <= 0 && $bumps->isEmpty())
                    <button class="btn wide xl" type="submit"><x-ico n="check"/>{{ __('checkout.place_free') }}</button>
                @elseif ($gateway || $total <= 0)
                    <button class="btn wide xl" type="submit"><x-ico n="lock"/><span>{{ __('store.product.pay', ['amount' => '']) }}</span><span data-total-text>{{ money($total) }}</span></button>
                @endif
                <div class="secure"><x-ico n="shield"/>{{ __('store.flow.secure') }}</div>

                {{-- Totals live inside the form so the bump script can update them --}}
                <span hidden data-total="{{ $total }}" data-format='@json(Storefront::moneyFormat())'></span>
            </form>

            <aside class="sum">
                <h3>{{ __('store.flow.summary') }}</h3>
                <div>
                    @foreach ($lines as $line)
                        <div class="li">
                            @include('partials.store.thumb', ['src' => Storefront::image($line->product, 96), 'type' => $line->product->type, 'w' => 56])
                            <span><b>{{ t($line->product->name) }}</b><small>{{ Storefront::typeLabel($line->product) }}@if ($line->quantity > 1) · × {{ bn_digits($line->quantity) }}@endif</small></span>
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
                        @if ($discount > 0)<div class="dc"><span>{{ __('checkout.discount') }} ({{ strtoupper($coupon->code) }})</span><span class="num">− {{ money($discount) }}</span></div>@endif
                        @if (($giftCardAmount ?? 0) > 0)<div class="dc"><span>{{ __('checkout.gift_card.method') }}</span><span class="num">− {{ money($giftCardAmount) }}</span></div>@endif
                        <div class="gt"><span>{{ __('checkout.total') }}</span><span class="num" data-sum-total>{{ $total > 0 ? money($total) : __('store.free') }}</span></div>
                    </div>
                    <a class="lk small mt-s" style="display:inline-block" href="{{ route('cart') }}">{{ __('store.flow.edit_cart') }}</a>
                </div>
            </aside>
        </div>
    </div>
</section>
@endsection
