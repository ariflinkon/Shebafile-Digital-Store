{{-- Profile (AccountController::profile): $user, $locales, $currencies. --}}
@extends('layouts.account')
@section('title', __('account.profile.title'))
@section('acc_title', __('account.profile.title'))
@section('acc_key', 'profile')

@section('acc_body')
    <form method="post" action="{{ route('account.profile.update') }}" class="pnl">
        @csrf @method('put')
        <h3><i><x-ico n="user"/></i>{{ __('account.profile.title') }}</h3>
        <div>
            <div class="g2">
                <div class="fld"><label class="l" for="name">{{ __('account.register.name') }}</label><input class="f" id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="120" autocomplete="name"></div>
                <div class="fld"><label class="l" for="email-ro">{{ __('account.register.email') }}</label><input class="f" id="email-ro" type="email" value="{{ $user->email }}" disabled></div>
            </div>
            <div class="fld"><label class="l" for="phone">{{ __('account.profile.phone') }}</label><input class="f" id="phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX"></div>
            <h4 class="sub-h">{{ __('store.acc.preferences') }}</h4>
            <div class="g2">
                <div class="fld"><label class="l" for="locale">{{ __('account.profile.language') }}</label>
                    <select class="f" id="locale" name="locale">
                        <option value="">{{ __('account.profile.auto') }}</option>
                        @foreach ($locales as $code => $meta)<option value="{{ $code }}" @selected($user->locale === $code)>{{ $meta['native'] }}</option>@endforeach
                    </select></div>
                <div class="fld"><label class="l" for="currency">{{ __('account.profile.currency') }}</label>
                    <select class="f" id="currency" name="currency">
                        <option value="">{{ __('account.profile.auto') }}</option>
                        @foreach ($currencies as $code => $currency)<option value="{{ $code }}" @selected($user->currency === $code)>{{ $code }} ({{ $currency['symbol'] }})</option>@endforeach
                    </select></div>
            </div>
            <h4 class="sub-h">{{ __('store.acc.notifications') }}</h4>
            <label class="ck"><input type="checkbox" name="email_marketing_consent" value="1" @checked($user->email_marketing_consent)>{{ __('account.profile.email_marketing') }}</label>
            <label class="ck mt-xs"><input type="checkbox" name="phone_marketing_consent" value="1" @checked($user->phone_marketing_consent)>{{ __('account.profile.phone_marketing') }}</label>
            <button class="btn mt-s" type="submit">{{ __('account.profile.save') }}</button>
        </div>
    </form>

    <form method="post" action="{{ route('account.password.update') }}" class="pnl">
        @csrf @method('put')
        <h3><i><x-ico n="lock"/></i>{{ __('account.profile.password_title') }}</h3>
        <div>
            @if ($user->hasPassword())
                <div class="fld"><label class="l" for="current_password">{{ __('account.profile.current_password') }}</label><input class="f" id="current_password" type="password" name="current_password" required autocomplete="current-password"></div>
            @endif
            <div class="g2">
                <div class="fld"><label class="l" for="password">{{ __('account.profile.new_password') }}</label><input class="f" id="password" type="password" name="password" required autocomplete="new-password"></div>
                <div class="fld"><label class="l" for="password_confirmation">{{ __('account.register.password_confirmation') }}</label><input class="f" id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
            </div>
            <button class="btn" type="submit">{{ __('account.profile.save') }}</button>
        </div>
    </form>

    @if ($user->socialAccounts->isNotEmpty())
        <div class="pnl">
            <h3><i><x-ico n="globe"/></i>{{ __('account.profile.linked_accounts') }}</h3>
            <div><ul class="flist">
                @foreach ($user->socialAccounts as $account)
                    <li><x-ico n="{{ $account->provider === 'facebook' ? 'fb' : 'check' }}"/><span>{{ ucfirst($account->provider) }}</span><small>{{ $account->email }}</small></li>
                @endforeach
            </ul></div>
        </div>
    @endif
@endsection
