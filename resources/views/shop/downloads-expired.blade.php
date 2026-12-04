{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('delivery.expired_title'))
@push('head')<meta name="robots" content="noindex, nofollow">@endpush
@section('content')
<div class="card">
    <h1>{{ __('delivery.expired_title') }}</h1>
    @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
    @include('partials.errors')
    <p class="muted">{{ __('delivery.expired_text', ['number' => $order->number]) }}</p>
    <form method="post" action="{{ route('order.downloads.resend', $order->number) }}">@csrf
        <label for="email">{{ __('account.login.email') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required>
        <button class="btn" type="submit">{{ __('delivery.send_fresh_link') }}</button>
    </form>
    <p class="muted" style="margin-top:12px"><a href="{{ route('account.downloads') }}">{{ __('delivery.or_sign_in') }}</a></p>
</div>
@endsection
