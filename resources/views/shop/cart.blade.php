{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('checkout.cart'))
@section('content')
<div class="card wide">
    <h1>{{ __('checkout.cart') }}</h1>
    @include('partials.errors')
    @if ($lines->isEmpty())
        <p>{{ __('checkout.cart_empty') }}</p>
        <a class="btn outline" href="{{ route('home') }}">{{ __('checkout.continue_shopping') }}</a>
    @else
        <table style="width:100%;border-collapse:collapse">
            @foreach ($lines as $line)
                <tr style="border-bottom:1px solid #eee">
                    <td style="padding:8px 0">{{ t($line->product->name) }}@if ($line->quantity > 1) × {{ bn_digits($line->quantity) }}@endif</td>
                    <td style="text-align:end">
                        @if ($line->product->isOnSale())<s class="muted">{{ money($line->product->regular_price) }}</s>@endif
                        {{ money($line->total()) }}
                    </td>
                    <td style="text-align:end">
                        <form method="post" action="{{ route('cart.remove', $line->product->id) }}">@csrf @method('delete')
                            <button class="btn link" type="submit">{{ __('checkout.remove') }}</button></form>
                    </td>
                </tr>
            @endforeach
        </table>

        @if ($coupon)
            <form method="post" action="{{ route('cart.coupon.remove') }}" class="muted">@csrf @method('delete')
                {{ __('checkout.coupon.label') }}: <strong>{{ strtoupper($coupon->code) }}</strong>
                <button class="btn link" type="submit">{{ __('checkout.coupon.remove') }}</button></form>
        @else
            <form method="post" action="{{ route('cart.coupon') }}" style="display:flex;gap:8px;margin-top:12px">@csrf
                <input type="text" name="coupon" value="{{ old('coupon') }}" placeholder="{{ __('checkout.coupon.label') }}" aria-label="{{ __('checkout.coupon.label') }}">
                <button class="btn" style="width:auto;margin:0" type="submit">{{ __('checkout.coupon.apply') }}</button>
            </form>
        @endif

        <p>{{ __('checkout.subtotal') }}: {{ money($subtotal) }}<br>
            @if ($discount > 0){{ __('checkout.discount') }}: − {{ money($discount) }}<br>@endif
            <strong>{{ __('checkout.total') }}: {{ money($total) }}</strong></p>
        <a class="btn" href="{{ route('checkout') }}">{{ __('checkout.to_checkout') }}</a>
    @endif
</div>
@endsection
