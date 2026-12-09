{{-- An order download link that has expired: ask for a fresh one by e-mail. --}}
@extends('layouts.auth')
@section('title', __('delivery.expired_title'))
@section('auth_tabs', 'none')

@section('auth_body')
    <div class="vmail"><x-ico n="clock" class="two"/></div>
    <h1 class="ah">{{ __('delivery.expired_title') }}</h1>
    <p class="muted mb">{{ __('delivery.expired_text', ['number' => $order->number]) }}</p>
    <form class="stack" method="post" action="{{ route('order.downloads.resend', $order->number) }}" data-once>
        @csrf
        <div class="fld"><label class="l" for="email">{{ __('account.login.email') }}</label><input class="f" id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
        <button class="btn wide" type="submit"><x-ico n="mail"/>{{ __('delivery.send_fresh_link') }}</button>
    </form>
    <p class="muted small mt-s"><a class="lk" href="{{ route('account.downloads') }}">{{ __('delivery.or_sign_in') }}</a></p>
@endsection
