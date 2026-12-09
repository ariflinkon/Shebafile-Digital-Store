@extends('layouts.app')

@section('title', __('account.forgot.title'))

@section('content')
    <div class="card">
        <h1>{{ __('account.forgot.title') }}</h1>
        <p class="muted">{{ __('account.forgot.intro') }}</p>
        @include('partials.errors')
        <form method="post" action="{{ route('password.email') }}">
            @csrf
            <label for="email">{{ __('account.login.email') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email', request()->query('email')) }}" required autofocus>
            <button class="btn" type="submit">{{ __('account.forgot.submit') }}</button>
        </form>
    </div>
@endsection
