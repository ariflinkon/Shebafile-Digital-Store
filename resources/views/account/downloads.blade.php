{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('account.dashboard.downloads'))
@section('content')
<div class="card wide">
    <p><a href="{{ route('account.dashboard') }}">← {{ __('account.dashboard.title') }}</a></p>
    <h1>{{ __('account.dashboard.downloads') }}</h1>
    @include('shop.partials.entitlements', ['entitlements' => $entitlements, 'showOrder' => true])
</div>
@endsection
