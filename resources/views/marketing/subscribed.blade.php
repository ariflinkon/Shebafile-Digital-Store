{{-- Newsletter double opt-in confirmed. --}}
@extends('layouts.auth')
@section('title', __('marketing.subscribed'))
@section('auth_tabs', 'none')

@section('auth_body')
    <div class="vmail"><x-ico n="tick" class="two"/></div>
    <h1 class="ah">{{ __('marketing.subscribed') }}</h1>
    <p class="muted mb">{{ __('marketing.subscribed_hint') }}</p>
    <div class="row">
        <a class="btn" href="{{ route('shop') }}">{{ __('marketing.continue') }}</a>
    </div>
@endsection
