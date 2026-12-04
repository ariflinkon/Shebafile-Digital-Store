{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', t($product->name))
@section('content')
<div class="card">
    <h1>{{ t($product->name) }}</h1>
    @if ($reason === 'drip')
        <p>{{ __('learn.drip_locked', ['date' => $opensAt->translatedFormat('j F Y')]) }}</p>
        <a class="btn outline" href="{{ route('learn.start', $product->slug) }}">{{ __('learn.continue') }}</a>
    @else
        <p>{{ __('learn.not_enrolled') }}</p>
        <a class="btn" href="{{ route('buy', $product->id) }}">{{ __('learn.buy') }}</a>
    @endif
</div>
@endsection
