@extends('layouts.app')

@section('title', __('account.login.title'))

@section('content')
    <div class="card">
        <h1>{{ __('account.login.title') }}</h1>
        @include('partials.errors')
        <form method="post" action="{{ route('login') }}">
            @csrf
            <label for="email">{{ __('account.login.email') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email">
            <label for="password">{{ __('account.login.password') }}</label>
            <input id="password" type="password" name="password" required autocomplete="current-password">
            <label class="check"><input type="checkbox" name="remember" value="1"> {{ __('account.login.remember') }}</label>
            <button class="btn" type="submit">{{ __('account.login.submit') }}</button>
        </form>
        @include('partials.social-buttons')
        <p class="muted"><a href="{{ route('password.request') }}">{{ __('account.login.forgot') }}</a> · <a href="{{ route('register') }}">{{ __('account.login.no_account') }}</a></p>
    </div>
@endsection
