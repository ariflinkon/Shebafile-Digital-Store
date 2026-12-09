{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('checkout.received.order', ['number' => $order->number]))
@section('content')
@if ($order->status === 'pending')
    <meta http-equiv="refresh" content="6">
@endif
<div class="card wide">
    @include('partials.errors')
    <p class="muted">{{ __('checkout.received.order', ['number' => $order->number]) }}</p>
    @if ($order->isPaid())
        <h1>{{ __('checkout.received.paid_title') }}</h1>
        <p>{{ __('checkout.received.paid_text', ['email' => $order->customer_email]) }}</p>
        @include('shop.partials.entitlements', ['entitlements' => $entitlements, 'licenses' => $licenses])
        @if ($order->user && ! $order->user->hasPassword() && ! auth('web')->check())
            <p><a href="{{ route('password.request') }}">{{ __('checkout.received.claim_account') }}</a></p>
        @endif
    @elseif ($order->status === 'on_hold')
        <h1>{{ __('checkout.received.on_hold_title') }}</h1>
        <p>{{ __('checkout.received.on_hold_text') }}</p>
    @elseif ($order->status === 'cancelled')
        <h1>{{ __('checkout.received.cancelled_title') }}</h1>
    @else
        <h1>{{ $order->status === 'failed' ? __('checkout.received.failed_title') : __('checkout.received.pending_title') }}</h1>
        @if ($order->status === 'pending')<p class="muted">{{ __('checkout.received.pending_text') }}</p>@endif
    @endif

    <table style="width:100%;border-collapse:collapse;margin-top:12px">
        @foreach ($order->items as $item)
            <tr style="border-bottom:1px solid #eee"><td style="padding:6px 0">{{ $item->name }}</td><td style="text-align:end">{{ money($item->total, 'BDT', false) }}</td></tr>
        @endforeach
        @if ((float) $order->discount_total > 0)
            <tr><td>{{ __('checkout.discount') }}</td><td style="text-align:end">− {{ money($order->discount_total, 'BDT', false) }}</td></tr>
        @endif
        <tr><td><strong>{{ __('checkout.total') }}</strong></td><td style="text-align:end"><strong>{{ money($order->total, 'BDT', false) }}</strong></td></tr>
    </table>

    @if ($order->isPayable())
        <form method="post" action="{{ route('order.pay', $order->number) }}">@csrf
            <input type="hidden" name="key" value="{{ $key }}">
            <button class="btn" type="submit">{{ __('checkout.received.pay_again') }}</button>
        </form>
    @endif
</div>
@endsection
