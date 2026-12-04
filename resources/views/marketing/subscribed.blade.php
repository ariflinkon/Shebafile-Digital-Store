{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('marketing.subscribed'))
@section('content')
<div class="card">
    <h1>{{ __('marketing.subscribed') }}</h1>
    <p>{{ __('marketing.subscribed_hint') }}</p>
    <p><a class="btn" href="{{ route('home') }}">{{ __('marketing.continue') }}</a></p>
</div>
@endsection
