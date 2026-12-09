@extends('layouts.auth')
@section('title', __('account.reset_form.title'))

@section('auth_body')
    <h1 class="ah">{{ __('account.reset_form.title') }}</h1>
    <form method="post" action="{{ route('password.store') }}" data-once>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="fld"><label class="l" for="email">{{ __('account.login.email') }}</label><input class="f" id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email"></div>
        <div class="fld"><label class="l" for="password">{{ __('account.profile.new_password') }}</label><input class="f" id="password" type="password" name="password" required autocomplete="new-password"></div>
        <div class="fld"><label class="l" for="password_confirmation">{{ __('account.register.password_confirmation') }}</label><input class="f" id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
        <button class="btn wide xl" type="submit">{{ __('account.reset_form.submit') }}</button>
    </form>
@endsection
