@extends('layouts.app')

@section('title', __('account.profile.title'))

@section('content')
    <div class="card wide">
        <h1>{{ __('account.profile.title') }}</h1>
        @include('partials.errors')
        <form method="post" action="{{ route('account.profile.update') }}">
            @csrf @method('put')
            <label for="name">{{ __('account.register.name') }}</label>
            <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required>
            <label>{{ __('account.register.email') }}</label>
            <input type="email" value="{{ $user->email }}" disabled>
            <label for="phone">{{ __('account.profile.phone') }}</label>
            <input id="phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}">
            <label for="locale">{{ __('account.profile.language') }}</label>
            <select id="locale" name="locale">
                <option value="">{{ __('account.profile.auto') }}</option>
                @foreach ($locales as $code => $meta)
                    <option value="{{ $code }}" @selected($user->locale === $code)>{{ $meta['native'] }}</option>
                @endforeach
            </select>
            <label for="currency">{{ __('account.profile.currency') }}</label>
            <select id="currency" name="currency">
                <option value="">{{ __('account.profile.auto') }}</option>
                @foreach ($currencies as $code => $currency)
                    <option value="{{ $code }}" @selected($user->currency === $code)>{{ $code }} ({{ $currency['symbol'] }})</option>
                @endforeach
            </select>
            <label class="check"><input type="checkbox" name="email_marketing_consent" value="1" @checked($user->email_marketing_consent)> {{ __('account.profile.email_marketing') }}</label>
            <label class="check"><input type="checkbox" name="phone_marketing_consent" value="1" @checked($user->phone_marketing_consent)> {{ __('account.profile.phone_marketing') }}</label>
            <button class="btn" type="submit">{{ __('account.profile.save') }}</button>
        </form>

        <h2>{{ __('account.profile.password_title') }}</h2>
        <form method="post" action="{{ route('account.password.update') }}">
            @csrf @method('put')
            @if ($user->hasPassword())
                <label for="current_password">{{ __('account.profile.current_password') }}</label>
                <input id="current_password" type="password" name="current_password" required autocomplete="current-password">
            @endif
            <label for="password">{{ __('account.profile.new_password') }}</label>
            <input id="password" type="password" name="password" required autocomplete="new-password">
            <label for="password_confirmation">{{ __('account.register.password_confirmation') }}</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
            <button class="btn" type="submit">{{ __('account.profile.save') }}</button>
        </form>

        @if ($user->socialAccounts->isNotEmpty())
            <h2>{{ __('account.profile.linked_accounts') }}</h2>
            <ul>
                @foreach ($user->socialAccounts as $account)
                    <li>{{ ucfirst($account->provider) }} ({{ $account->email }})</li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
