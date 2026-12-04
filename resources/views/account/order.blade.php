{{-- One order (AccountController::order): $order (items, notes), $entitlements, $licenses. --}}
@extends('layouts.account')
@section('title', __('checkout.received.order', ['number' => $order->number]))
@section('acc_title', __('checkout.received.order', ['number' => $order->number]))
@section('acc_key', 'orders')

@section('acc_hero')
    <div class="oid">
        <span>{{ bn_digits($order->created_at->translatedFormat('j F Y, g:i A')) }}</span>
        <span>{{ __('account.orders.statuses.'.$order->status) }}</span>
        <span>{{ __('checkout.total') }} <b>{{ money($order->total, 'BDT', false) }}</b></span>
    </div>
@endsection

@section('acc_body')
    <div class="pnl"><div>
        @foreach ($order->items as $item)
            <div class="tot"><div><span>{{ $item->name }}@if ($item->quantity > 1) × {{ bn_digits($item->quantity) }}@endif</span><span class="num">{{ money($item->total, 'BDT', false) }}</span></div></div>
        @endforeach
        <div class="tot">
            @if ((float) $order->discount_total > 0)<div class="dc"><span>{{ __('checkout.discount') }}</span><span class="num">− {{ money($order->discount_total, 'BDT', false) }}</span></div>@endif
            <div class="gt"><span>{{ __('checkout.total') }}</span><span class="num">{{ money($order->total, 'BDT', false) }}</span></div>
        </div>
        @if (! $order->isPaid() && $order->isPayable() && $order->order_key)
            <form method="post" action="{{ route('order.pay', $order->number) }}" class="mt-s" data-once>@csrf
                <input type="hidden" name="key" value="{{ $order->order_key }}">
                <button class="btn" type="submit"><x-ico n="lock"/>{{ __('checkout.received.pay_again') }}</button>
            </form>
        @endif
        @if (Route::has('order.invoice') && $order->order_key)<a class="lk mt-s" href="{{ route('order.invoice', [$order, 'key' => $order->order_key]) }}" target="_blank" rel="noopener"><x-ico n="receipt"/>{{ __('store.acc.invoice') }}</a>@endif
    </div></div>

    @if ($order->isPaid())
        <div class="ap">
            <h2><x-ico n="dl" class="two"/>{{ __('account.dashboard.downloads') }}</h2>
            @include('shop.partials.entitlements', ['entitlements' => $entitlements, 'licenses' => $licenses])
        </div>
    @endif

    @if ($order->notes->isNotEmpty())
        <div class="ap">
            <h2><x-ico n="bell" class="two"/>{{ __('account.orders.updates') }}</h2>
            <ol class="tline">
                @foreach ($order->notes as $note)
                    <li><p>{{ $note->note }}</p><time datetime="{{ $note->created_at->toIso8601String() }}">{{ $note->created_at->diffForHumans() }}</time></li>
                @endforeach
            </ol>
        </div>
    @endif
@endsection
