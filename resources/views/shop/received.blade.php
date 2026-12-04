{{-- Thank-you / order status page (CheckoutController::received): $order, $key, $entitlements, $licenses. --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@section('title', __('checkout.received.order', ['number' => $order->number]))
@section('noindex', '1')

@php
    $paid = $order->isPaid();
    [$icon, $title, $text] = match (true) {
        $paid => ['check', __('checkout.received.paid_title'), __('checkout.received.paid_text', ['email' => $order->customer_email])],
        $order->status === 'on_hold' => ['clock', __('checkout.received.on_hold_title'), __('checkout.received.on_hold_text')],
        $order->status === 'cancelled' => ['x', __('checkout.received.cancelled_title'), null],
        $order->status === 'failed' => ['warn', __('checkout.received.failed_title'), null],
        default => ['clock', __('checkout.received.pending_title'), __('checkout.received.pending_text')],
    };
    $boughtIds = $order->items->pluck('product_id')->all();
    $more = $paid ? Storefront::productsByIds(array_slice(array_values(array_diff(Storefront::home()['tabs']['popular'] ?? [], $boughtIds)), 0, 4)) : collect();
@endphp

@push('head')
    @if ($order->status === 'pending')<meta http-equiv="refresh" content="6">@endif
@endpush

@section('content')
<section class="ph dots tyh">
    <div class="wrap">
        <div @class(['seal', 'wait' => ! $paid && in_array($order->status, ['pending', 'on_hold'], true), 'bad' => in_array($order->status, ['failed', 'cancelled'], true)])><x-ico n="{{ $icon }}"/></div>
        <h1>{{ $title }}</h1>
        @if ($text)<p class="sub">{{ $text }}</p>@endif
        <div class="oid">
            <span>{{ __('checkout.received.order', ['number' => '']) }}<b>{{ $order->number }}</b></span>
            <span>{{ __('checkout.total') }} <b>{{ money($order->total, 'BDT', false) }}</b></span>
        </div>
    </div>
</section>

<section class="band coband">
    <div class="wrap">
        @include('partials.store.steps', ['step' => $paid ? 4 : 3])
        @include('partials.errors')

        @if ($paid)
            @include('shop.partials.entitlements', ['entitlements' => $entitlements, 'licenses' => $licenses])
            @if ($order->user && ! $order->user->hasPassword() && ! auth('web')->check())
                <div class="claim">
                    <x-ico n="user" class="two"/>
                    <div><b>{{ __('store.flow.claim_title') }}</b><p class="muted">{{ __('checkout.received.claim_account') }}</p></div>
                    <a class="btn" href="{{ route('password.request') }}">{{ __('store.flow.claim_cta') }}</a>
                </div>
            @endif
        @endif

        <div class="osum">
            <h2>{{ __('store.flow.summary') }}</h2>
            <div class="pnl"><div>
                @foreach ($order->items as $item)
                    <div class="tot"><div><span>{{ $item->name }}@if ($item->quantity > 1) × {{ bn_digits($item->quantity) }}@endif</span><span class="num">{{ money($item->total, 'BDT', false) }}</span></div></div>
                @endforeach
                <div class="tot">
                    @if ((float) $order->discount_total > 0)<div class="dc"><span>{{ __('checkout.discount') }}</span><span class="num">− {{ money($order->discount_total, 'BDT', false) }}</span></div>@endif
                    <div class="gt"><span>{{ __('checkout.total') }}</span><span class="num">{{ money($order->total, 'BDT', false) }}</span></div>
                </div>
                @if ($order->isPayable())
                    <form method="post" action="{{ route('order.pay', $order->number) }}" class="mt-s" data-once>@csrf
                        <input type="hidden" name="key" value="{{ $key }}">
                        <button class="btn wide xl" type="submit"><x-ico n="lock"/>{{ __('checkout.received.pay_again') }}</button>
                    </form>
                @endif
                @if (Route::has('order.invoice') && $order->order_key)<a class="lk mt-s" href="{{ route('order.invoice', [$order, 'key' => $order->order_key]) }}" target="_blank" rel="noopener"><x-ico n="receipt"/>{{ __('store.acc.invoice') }}</a>@endif
            </div></div>
        </div>

        @if ($more->isNotEmpty())
            <h2 class="tyup">{{ __('store.flow.more') }}</h2>
            <div class="grid">@foreach ($more as $p)<x-product-card :product="$p"/>@endforeach</div>
        @endif
    </div>
</section>
@endsection
