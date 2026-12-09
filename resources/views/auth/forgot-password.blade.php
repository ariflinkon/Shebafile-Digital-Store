@extends('layouts.auth')
@section('title', __('account.forgot.title'))

@section('auth_body')
    <h1 class="ah">{{ __('account.forgot.title') }}</h1>
    <p class="muted mb">{{ __('account.forgot.intro') }}</p>
    <form method="post" action="{{ route('password.email') }}" data-once>
        @csrf
        <div class="fld"><label class="l" for="email">{{ __('account.login.email') }}</label><input class="f" id="email" type="email" name="email" value="{{ old('email', request()->query('email')) }}" required autofocus autocomplete="email"></div>
        <button class="btn wide xl" type="submit">{{ __('account.forgot.submit') }}</button>
    </form>
    <p class="mt-s"><a class="lk small" href="{{ route('login') }}"><x-ico n="left"/> {{ __('account.login.title') }}</a></p>
@endsection
