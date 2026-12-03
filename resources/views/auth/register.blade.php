@extends('layouts.app')

@section('title', __('account.register.title'))

@section('content')
    <div class="card">
        <h1>{{ __('account.register.title') }}</h1>
        @include('partials.errors')
        @if ($registrationEnabled)
            <form method="post" action="{{ route('register') }}">
                @csrf
                <label for="name">{{ __('account.register.name') }}</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required autocomplete="name">
                <label for="email">{{ __('account.register.email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email">
                <label for="password">{{ __('account.register.password') }}</label>
                <input id="password" type="password" name="password" required autocomplete="new-password">
                <label for="password_confirmation">{{ __('account.register.password_confirmation') }}</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                <label class="check"><input type="checkbox" name="email_marketing_consent" value="1" @checked(old('email_marketing_consent'))> {{ __('account.register.marketing') }}</label>
                <button class="btn" type="submit">{{ __('account.register.submit') }}</button>
            </form>
            @include('partials.social-buttons')
        @else
            <p>{{ __('account.register.disabled') }}</p>
        @endif
        <p class="muted"><a href="{{ route('login') }}">{{ __('account.register.have_account') }}</a></p>
    </div>
@endsection
