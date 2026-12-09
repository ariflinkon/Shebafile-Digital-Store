{{-- Signed download page for an order (DownloadController): $order, $entitlements, $licenses. --}}
@extends('layouts.app')
@section('title', __('delivery.page_title', ['number' => $order->number]))
@section('noindex', '1')

@section('content')
<section class="ph dots">
    <div class="wrap">
        <h1>{{ __('delivery.page_title', ['number' => $order->number]) }}</h1>
        <p class="sub">{{ __('delivery.page_intro') }}</p>
    </div>
</section>
<section class="band coband">
    <div class="wrap">
        @include('partials.errors')
        @include('shop.partials.entitlements', ['entitlements' => $entitlements, 'licenses' => $licenses])
        @guest('web')
            <p class="c muted mt-s"><a class="lk" href="{{ route('login') }}">{{ __('delivery.or_sign_in') }}</a></p>
        @endguest
    </div>
</section>
@endsection
