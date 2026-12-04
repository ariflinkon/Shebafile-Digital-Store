{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('delivery.page_title', ['number' => $order->number]))
@push('head')<meta name="robots" content="noindex, nofollow">@endpush
@section('content')
<div class="card wide">
    <h1>{{ __('delivery.page_title', ['number' => $order->number]) }}</h1>
    <p class="muted">{{ __('delivery.page_intro') }}</p>
    @include('shop.partials.entitlements', ['entitlements' => $entitlements, 'licenses' => $licenses])
</div>
@endsection
