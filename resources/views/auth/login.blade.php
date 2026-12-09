@extends('layouts.auth')
@section('title', __('account.login.title'))
@section('auth_tabs', 'login')

@section('auth_body')
    <h1 class="ah">{{ __('store.auth.welcome_back') }}</h1>
    @include('partials.social-buttons')
    <form method="post" action="{{ route('login') }}" data-once>
        @csrf
        <div class="fld"><label class="l" for="email">{{ __('account.login.email') }}</label><input class="f" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email"></div>
        <div class="fld"><label class="l" for="password">{{ __('account.login.password') }}</label><input class="f" id="password" type="password" name="password" required autocomplete="current-password"></div>
        <div class="rowb">
            <label class="ck"><input type="checkbox" name="remember" value="1" checked>{{ __('account.login.remember') }}</label>
            <a class="lk small" href="{{ route('password.request') }}">{{ __('account.login.forgot') }}</a>
        </div>
        <div class="capt">{{ captcha('login') }}</div>
        @error('captcha')<p class="err small">{{ $message }}</p>@enderror
        <button class="btn wide xl" type="submit">{{ __('account.login.submit') }}</button>
    </form>
    <p class="muted small mt-s">{{ __('store.auth.guest_note') }}</p>
@endsection
