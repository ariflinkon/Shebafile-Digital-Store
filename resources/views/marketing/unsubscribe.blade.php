{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('marketing.unsubscribe'))
@section('content')
<div class="card">
    <h1>{{ __('marketing.unsubscribe') }}</h1>
    @if ($done)
        <p>{{ __('marketing.unsubscribed', ['channel' => __('marketing.channels.'.$channel)]) }}</p>
        <p class="muted">{{ __('marketing.unsubscribed_hint') }}</p>
    @else
        <p>{{ __('marketing.unsubscribe_confirm', ['channel' => __('marketing.channels.'.$channel), 'email' => $user->email]) }}</p>
        <form method="post" action="{{ $action }}">
            @csrf
            <button class="btn" type="submit">{{ __('marketing.unsubscribe') }}</button>
        </form>
    @endif
</div>
@endsection
