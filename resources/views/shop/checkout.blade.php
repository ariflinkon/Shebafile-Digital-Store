{{-- Checkout (CheckoutController::show): $lines, $bumps (CartLine), $coupon, $subtotal, $discount, $total, $gateway, $user, $checkoutToken.
     Design: Admin → Settings → Checkout → Checkout design (modern_split | minimal_single | stepped_card | compact_express). --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@section('title', __('checkout.checkout'))
@section('noindex', '1')

@section('content')
<section class="band coband">
    <div class="wrap">
        @include('partials.store.steps', ['step' => 2])
        @php($tpl = \App\Support\CheckoutLayout::template())
        @php($pay = \App\Support\CheckoutLayout::paymentBanner())
        <div class="co tpl-{{ str_replace('_', '-', $tpl) }}">
            @if ($tpl === 'minimal_single')
                {{-- Minimal: the order summary folds open above the form --}}
                <details class="sum sumfold" @if ($errors->has('gift_card')) open @endif>
                    <summary><span><x-ico n="cart"/>{{ __('store.flow.summary') }}</span><b class="num" data-sum-total>{{ $total > 0 ? money($total) : __('store.free') }}</b><x-ico n="down"/></summary>
                    @include('shop.partials.checkout-summary')
                </details>
            @endif
            <form method="post" action="{{ route('checkout.store') }}" id="checkout-form" data-once data-capture="{{ route('checkout.capture') }}">
                @csrf
                <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
                @include('partials.errors')
                @if ($tpl === 'stepped_card')
                    <ol class="costeps" aria-hidden="true">
                        <li class="on"><i>{{ bn_digits(1) }}</i>{{ __('store.flow.contact') }}</li>
                        <li><i>{{ bn_digits(2) }}</i>{{ __('store.flow.payment') }}</li>
                        <li><i>{{ bn_digits(3) }}</i>{{ __('checkout.template.confirm') }}</li>
                    </ol>
                @endif

                <div class="pnl">
                    <h3><i>{{ bn_digits(1) }}</i>{{ __('store.flow.contact') }}</h3>
                    <div>
                        <div class="g2">
                            <div class="fld"><label class="l" for="name">{{ __('checkout.name') }} <i>*</i></label><input class="f" type="text" id="name" name="name" value="{{ old('name', $user?->name) }}" required maxlength="120" autocomplete="name"></div>
                            <div class="fld"><label class="l" for="email">{{ __('checkout.email') }} <i>*</i></label><input class="f" type="email" id="email" name="email" value="{{ old('email', $user?->email) }}" required maxlength="191" autocomplete="email" @if ($user) readonly @endif></div>
                        </div>
                        @include('partials.store.checkout-fields', ['prefix' => 'co'])
                        <label class="ck sm"><input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent'))>{{ __('checkout.marketing_consent') }}</label>
                        <p class="muted small mt-s">{{ __('checkout.email_hint') }}
                            @guest('web') {{ __('store.flow.account_note') }} {{ __('checkout.have_account') }} <a class="lk" href="{{ route('login') }}">{{ __('store.login') }}</a>@endguest
                        </p>
                    </div>
                </div>

                @unless ($tpl === 'compact_express' && $gateway && $total > 0)
                <div class="pnl">
                    <h3><i>{{ bn_digits(2) }}</i>{{ __('store.flow.payment') }}</h3>
                    <div>
                        @if ($total <= 0)
                            <p class="muted">{{ __('checkout.free') }}</p>
                        @elseif ($gateway)
                            <label class="epsopt paycard"><input type="radio" checked readonly>
                                <span class="payimg"><img src="{{ $pay['image'] }}" alt="{{ $pay['text'] ?: $gateway->title().': bKash, Nagad, Rocket, Visa, Mastercard' }}" width="1600" height="276"></span>
                                @if ($pay['text'])<span class="paytxt"><x-ico n="shield"/>{{ $pay['text'] }}</span>@endif
                            </label>
                            <p class="muted small mt-s">{{ __('store.flow.payment_note') }}</p>
                        @else
                            <div class="alert">{{ __('checkout.no_gateway') }}</div>
                        @endif
                    </div>
                </div>
                @endunless

                @foreach ($bumps as $bump)
                    <div class="bump">
                        <label class="ck"><input type="checkbox" name="bumps[]" value="{{ $bump->product->id }}" data-bump-price="{{ $bump->unitPrice }}" @checked(in_array($bump->product->id, old('bumps', [])))>{{ __('store.product.bump_title', ['price' => money($bump->unitPrice)]) }}: {{ t($bump->product->name) }}</label>
                        @if ($bump->unitPrice < $bump->product->price())<p>{{ __('store.product.bump_note', ['price' => money($bump->product->price())]) }}</p>@endif
                    </div>
                @endforeach

                @if ($terms = setting('checkout.terms_page_url'))
                    <label class="ck" style="margin-bottom:16px"><input type="checkbox" name="terms" value="1" required><a class="lk" href="{{ $terms }}" target="_blank" rel="noopener">{{ __('checkout.terms') }}</a></label>
                @endif

                <div class="capt">{{ captcha('checkout') }}</div>
                @error('captcha')<p class="err small">{{ $message }}</p>@enderror
                <div class="cocta">
                    @if ($tpl === 'compact_express' && $gateway && $total > 0)
                        <span class="paybadge" title="{{ $pay['text'] ?: $gateway->title() }}"><img src="{{ $pay['image'] }}" alt="{{ $pay['text'] ?: $gateway->title() }}" width="1600" height="276">@if ($pay['text'])<small>{{ $pay['text'] }}</small>@endif</span>
                    @endif
                    @if ($total <= 0 && $bumps->isEmpty())
                        <button class="btn wide xl" type="submit"><x-ico n="check"/>{{ __('checkout.place_free') }}</button>
                    @elseif ($gateway || $total <= 0)
                        <button class="btn wide xl" type="submit"><x-ico n="lock"/><span>{{ __('store.product.pay', ['amount' => '']) }}</span><span data-total-text>{{ money($total) }}</span></button>
                    @endif
                </div>
                @if ($tpl === 'stepped_card')
                    <div class="trustbar">
                        <span><x-ico n="shield"/>{{ __('store.flow.secure') }}</span>
                        <span><x-ico n="mail"/>{{ __('checkout.template.instant') }}</span>
                        <span><x-ico n="head"/>{{ __('checkout.template.support') }}</span>
                    </div>
                @else
                    <div class="secure"><x-ico n="shield"/>{{ __('store.flow.secure') }}</div>
                @endif

                {{-- Totals live inside the form so the bump script can update them --}}
                <span hidden data-total="{{ $total }}" data-format='@json(Storefront::moneyFormat())'></span>
            </form>

            @unless ($tpl === 'minimal_single')
                <aside class="sum">
                    <h3>{{ __('store.flow.summary') }}</h3>
                    @include('shop.partials.checkout-summary')
                </aside>
            @endunless
        </div>
        @include('partials.store.recent-orders', ['orders' => $recentOrders ?? []])
    </div>
</section>
@endsection
