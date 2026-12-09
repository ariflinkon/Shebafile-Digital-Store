{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('checkout.received.order', ['number' => $order->number]))
@section('content')
<div class="card wide">
    <p><a href="{{ route('account.orders') }}">← {{ __('account.orders.title') }}</a></p>
    <h1>{{ __('checkout.received.order', ['number' => $order->number]) }}</h1>
    <p class="muted">{{ $order->created_at->translatedFormat('j F Y, g:i A') }} · {{ __('account.orders.statuses.'.$order->status) }}</p>

    <table style="width:100%;border-collapse:collapse;margin-top:12px">
        @foreach ($order->items as $item)
            <tr style="border-bottom:1px solid #eee"><td style="padding:6px 0">{{ $item->name }}@if ($item->quantity > 1) ×{{ $item->quantity }}@endif</td><td style="text-align:end">{{ money($item->total, 'BDT', false) }}</td></tr>
        @endforeach
        @if ((float) $order->discount_total > 0)
            <tr><td>{{ __('checkout.discount') }}</td><td style="text-align:end">− {{ money($order->discount_total, 'BDT', false) }}</td></tr>
        @endif
        <tr><td><strong>{{ __('checkout.total') }}</strong></td><td style="text-align:end"><strong>{{ money($order->total, 'BDT', false) }}</strong></td></tr>
    </table>

    @if ($order->isPaid())
        <h2 style="margin-top:24px">{{ __('account.dashboard.downloads') }}</h2>
        @include('shop.partials.entitlements', ['entitlements' => $entitlements, 'licenses' => $licenses])
    @elseif ($order->isPayable() && $order->order_key)
        <form method="post" action="{{ route('order.pay', $order->number) }}">@csrf
            <input type="hidden" name="key" value="{{ $order->order_key }}">
            <button class="btn" type="submit">{{ __('checkout.received.pay_again') }}</button>
        </form>
    @endif

    @if ($order->notes->isNotEmpty())
        <h2 style="margin-top:24px">{{ __('account.orders.updates') }}</h2>
        @foreach ($order->notes as $note)
            <p>{{ $note->note }} <span class="muted">· {{ $note->created_at->diffForHumans() }}</span></p>
        @endforeach
    @endif
</div>
@endsection
