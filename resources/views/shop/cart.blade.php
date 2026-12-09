{{-- Cart (CartController::show): $lines, $coupon, $subtotal, $discount, $total. --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@section('title', __('checkout.cart'))
@section('noindex', '1')

@section('content')
<section class="band coband">
    <div class="wrap">
        @include('partials.store.steps', ['step' => 1])
        @if ($lines->isEmpty())
            <div class="cempty">
                <x-ico n="cart" class="two"/>
                <h1>{{ __('checkout.cart_empty') }}</h1>
                <p>{{ __('store.flow.empty_text') }}</p>
                <a class="btn" href="{{ route('shop') }}">{{ __('checkout.continue_shopping') }}<x-ico n="arrow"/></a>
            </div>
        @else
            <div class="co">
                <div>
                    <h1>{{ __('checkout.cart') }}</h1>
                    @include('partials.errors')
                    <div class="pnl"><div class="cart-l">
                        @foreach ($lines as $line)
                            @php($p = $line->product)
                            <div class="li">
                                <a href="{{ $p->url() }}" tabindex="-1" aria-hidden="true">@include('partials.store.thumb', ['src' => Storefront::image($p, 96), 'type' => $p->type, 'w' => 64])</a>
                                <span>
                                    <a href="{{ $p->url() }}"><b>{{ t($p->name) }}</b></a>
                                    @if ($line->variant)<em class="tierl">{{ t($line->variant->name) }}</em>@endif
                                    <small>{{ Storefront::typeLabel($p) }}@if ($line->quantity > 1) · × {{ bn_digits($line->quantity) }}@endif</small>
                                </span>
                                <span class="pr">
                                    <b>{{ $line->total() > 0 ? money($line->total()) : __('store.free') }}</b>
                                    @php($was = $line->variant ? (float) $line->variant->regular_price : (float) $p->regular_price)
                                    @if ($was > $line->unitPrice)<s>{{ money($was * $line->quantity) }}</s>@endif
                                </span>
                                <form method="post" action="{{ route('cart.remove', $p->id) }}">@csrf @method('delete')
                                    <button class="x" type="submit" aria-label="{{ __('checkout.remove') }}: {{ t($p->name) }}"><x-ico n="x"/>{{ __('checkout.remove') }}</button>
                                </form>
                            </div>
                        @endforeach
                    </div></div>
                    <a class="lk" href="{{ route('shop') }}"><x-ico n="left"/> {{ __('checkout.continue_shopping') }}</a>
                </div>
                <aside class="sum">
                    <h3>{{ __('store.flow.summary') }}</h3>
                    <div>
                        @if ($coupon && ($automaticOffer ?? false))
                            <div class="cpn-on auto"><span><x-ico n="sparkle"/> {{ __('store.flow.offer_applied') }}@if ($coupon->description): <b>{{ $coupon->description }}</b>@endif</span></div>
                        @elseif ($coupon)
                            <form method="post" action="{{ route('cart.coupon.remove') }}" class="cpn-on">@csrf @method('delete')
                                <span><x-ico n="tag"/> {{ __('checkout.coupon.label') }}: <b>{{ strtoupper($coupon->code) }}</b></span>
                                <button type="submit">{{ __('checkout.coupon.remove') }}</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('cart.coupon') }}" class="cpn">@csrf
                                <input class="f" type="text" name="coupon" value="{{ old('coupon') }}" placeholder="{{ __('checkout.coupon.label') }}" aria-label="{{ __('checkout.coupon.label') }}" autocomplete="off">
                                <button class="btn sm" type="submit">{{ __('checkout.coupon.apply') }}</button>
                            </form>
                        @endif
                        <div class="tot">
                            <div><span>{{ __('checkout.subtotal') }}</span><span class="num">{{ money($subtotal) }}</span></div>
                            @if ($discount > 0)<div class="dc"><span>{{ __('checkout.discount') }}</span><span class="num">− {{ money($discount) }}</span></div>@endif
                            <div class="gt"><span>{{ __('checkout.total') }}</span><span class="num">{{ $total > 0 ? money($total) : __('store.free') }}</span></div>
                        </div>
                        <a class="btn wide xl mt-s" href="{{ route('checkout') }}"><x-ico n="lock"/>{{ __('checkout.to_checkout') }}</a>
                        <div class="trust3">@foreach (__('store.flow.trust') as $point)<div><x-ico n="check"/>{{ $point }}</div>@endforeach</div>
                    </div>
                </aside>
            </div>
        @endif
    </div>
</section>
@endsection
