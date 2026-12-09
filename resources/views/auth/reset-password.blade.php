@extends('layouts.app')

@section('title', __('account.reset_form.title'))

@section('content')
    <div class="card">
        <h1>{{ __('account.reset_form.title') }}</h1>
        @include('partials.errors')
        <form method="post" action="{{ route('password.store') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <label for="email">{{ __('account.login.email') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required>
            <label for="password">{{ __('account.profile.new_password') }}</label>
            <input id="password" type="password" name="password" required autocomplete="new-password">
            <label for="password_confirmation">{{ __('account.register.password_confirmation') }}</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
            <button class="btn" type="submit">{{ __('account.reset_form.submit') }}</button>
        </form>
    </div>
@endsection
