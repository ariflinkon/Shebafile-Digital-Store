@extends('layouts.auth')
@section('title', __('account.register.title'))
@section('auth_tabs', 'register')

@section('auth_body')
    <h1 class="ah">{{ __('account.register.title') }}</h1>
    @if ($registrationEnabled)
        @include('partials.social-buttons')
        <form method="post" action="{{ route('register') }}" data-once>
            @csrf
            <div class="fld"><label class="l" for="name">{{ __('account.register.name') }}</label><input class="f" id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></div>
            <div class="fld"><label class="l" for="email">{{ __('account.register.email') }}</label><input class="f" id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
            <div class="g2">
                <div class="fld"><label class="l" for="password">{{ __('account.register.password') }}</label><input class="f" id="password" type="password" name="password" required autocomplete="new-password"></div>
                <div class="fld"><label class="l" for="password_confirmation">{{ __('account.register.password_confirmation') }}</label><input class="f" id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
            </div>
            <label class="ck sm mb"><input type="checkbox" name="email_marketing_consent" value="1" @checked(old('email_marketing_consent'))>{{ __('account.register.marketing') }}</label>
            <div class="capt">{{ captcha('register') }}</div>
            @error('captcha')<p class="err small">{{ $message }}</p>@enderror
            <button class="btn wide xl" type="submit">{{ __('account.register.submit') }}</button>
        </form>
        <p class="muted small mt-s">{{ __('store.auth.guest_note') }}</p>
    @else
        <div class="alert info">{{ __('account.register.disabled') }}</div>
        <a class="btn out" href="{{ route('login') }}">{{ __('account.register.have_account') }}</a>
    @endif
@endsection
