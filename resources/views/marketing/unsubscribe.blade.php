{{-- One-click unsubscribe from e-mail, SMS or WhatsApp marketing (link in every message). --}}
@extends('layouts.auth')
@section('title', __('marketing.unsubscribe'))
@section('auth_tabs', 'none')

@section('auth_body')
    <div class="vmail"><x-ico n="{{ $done ? 'tick' : 'mail' }}" class="two"/></div>
    <h1 class="ah">{{ __('marketing.unsubscribe') }}</h1>
    @if ($done)
        <p class="mb">{{ __('marketing.unsubscribed', ['channel' => __('marketing.channels.'.$channel)]) }}</p>
        <p class="muted mb">{{ __('marketing.unsubscribed_hint') }}</p>
        <a class="btn out" href="{{ route('home') }}">{{ __('marketing.continue') }}</a>
    @else
        <p class="muted mb">{{ __('marketing.unsubscribe_confirm', ['channel' => __('marketing.channels.'.$channel), 'email' => $user->email]) }}</p>
        <form method="post" action="{{ $action }}" data-once>
            @csrf
            <button class="btn wide" type="submit">{{ __('marketing.unsubscribe') }}</button>
        </form>
    @endif
@endsection
