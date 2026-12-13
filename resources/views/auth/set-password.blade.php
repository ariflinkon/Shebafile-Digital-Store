{{-- Set a password for the account an order made (SetPasswordController): $order, $email, $action (the signed URL). --}}
@extends('layouts.auth')
@section('title', __('account.set_password.title'))
@section('auth_tabs', 'none')

@section('auth_body')
    <h1 class="ah">{{ __('account.set_password.title') }}</h1>
    <p class="muted">{{ __('account.set_password.intro', ['number' => $order->number]) }}</p>
    <form method="post" action="{{ $action }}" class="setpw" data-once>
        @csrf
        <div class="fld">
            <label class="l" for="sp-email">{{ __('account.set_password.username') }}</label>
            <input class="f" id="sp-email" type="email" value="{{ $email }}" readonly autocomplete="username">
        </div>
        <div class="fld">
            <label class="l" for="sp-password">{{ __('account.profile.new_password') }}</label>
            <input class="f" id="sp-password" type="password" name="password" required minlength="8" autocomplete="new-password" autofocus>
            <small class="muted">{{ __('account.set_password.rule') }}</small>
        </div>
        <div class="fld">
            <label class="l" for="sp-password2">{{ __('account.register.password_confirmation') }}</label>
            <input class="f" id="sp-password2" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
        </div>
        <button class="btn wide xl" type="submit"><x-ico n="lock"/>{{ __('account.set_password.submit') }}</button>
    </form>
@endsection
