{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('delivery.blocked_title'))
@section('content')
<div class="card">
    <h1>{{ __('delivery.blocked_title') }}</h1>
    <p>{{ __('delivery.blocked.'.$reason) }}</p>
    <p class="muted">{{ t($entitlement->product?->name) }}</p>
</div>
@endsection
