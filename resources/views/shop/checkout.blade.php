{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('checkout.checkout'))
@section('content')
<div class="card wide">
    <h1>{{ __('checkout.checkout') }}</h1>
    @include('partials.errors')
    @guest('web')
        <p class="muted">{{ __('checkout.have_account') }} <a href="{{ route('login') }}">{{ __('account.login.title') }}</a></p>
    @endguest

    <form method="post" action="{{ route('checkout.store') }}" id="checkout-form">
        @csrf
        <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
        <h2>{{ __('checkout.your_details') }}</h2>
        <label for="name">{{ __('checkout.name') }}</label>
        <input type="text" id="name" name="name" value="{{ old('name', $user?->name) }}" required autocomplete="name">
        <label for="email">{{ __('checkout.email') }}</label>
        <input type="email" id="email" name="email" value="{{ old('email', $user?->email) }}" required autocomplete="email" @if ($user) readonly @endif>
        <div class="muted">{{ __('checkout.email_hint') }}</div>
        <label for="phone">{{ __('checkout.phone') }}</label>
        <input type="tel" id="phone" name="phone" value="{{ old('phone', $user?->phone) }}" @if (setting('checkout.require_phone', true)) required @endif autocomplete="tel" inputmode="tel" placeholder="01XXXXXXXXX">

        @if ($bumps->isNotEmpty())
            <h2>{{ __('checkout.bump_title') }}</h2>
            @foreach ($bumps as $bump)
                <label class="check"><input type="checkbox" name="bumps[]" value="{{ $bump->product->id }}" @checked(in_array($bump->product->id, old('bumps', [])))>
                    {{ t($bump->product->name) }}: <strong>{{ money($bump->unitPrice) }}</strong>
                    @if ($bump->unitPrice < $bump->product->price())<s class="muted">{{ money($bump->product->price()) }}</s>@endif
                </label>
            @endforeach
        @endif

        <h2>{{ __('checkout.total') }}</h2>
        @foreach ($lines as $line)
            <div>{{ t($line->product->name) }}: {{ money($line->total()) }}</div>
        @endforeach
        @if ($discount > 0)<div>{{ __('checkout.discount') }} ({{ strtoupper($coupon->code) }}): − {{ money($discount) }}</div>@endif
        <p><strong>{{ __('checkout.total') }}: {{ money($total) }}</strong></p>

        <label class="check"><input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent'))> {{ __('checkout.marketing_consent') }}</label>
        @if (setting('checkout.terms_page_url'))
            <label class="check"><input type="checkbox" name="terms" value="1" required>
                <a href="{{ setting('checkout.terms_page_url') }}" target="_blank" rel="noopener">{{ __('checkout.terms') }}</a></label>
        @endif

        @if ($total <= 0)
            <button class="btn" type="submit">{{ __('checkout.place_free') }}</button>
        @elseif ($gateway)
            <button class="btn" type="submit">{{ __('checkout.pay', ['amount' => money($total)]) }}</button>
            <p class="muted">{{ $gateway->title() }}. {{ __('checkout.secure') }}</p>
        @else
            <div class="alert">{{ __('checkout.no_gateway') }}</div>
        @endif
    </form>
</div>
<script>
    // One submit only: the server also ignores repeats of the same checkout token.
    const checkoutForm = document.getElementById('checkout-form');
    checkoutForm.addEventListener('submit', e => {
        e.target.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true);
    });
    // Save the contact details as they are typed, so a reminder can be sent if the order is not finished.
    let captured = '';
    const capture = () => {
        const f = new FormData(checkoutForm), body = new FormData();
        ['name', 'email', 'phone', '_token'].forEach(k => body.append(k, f.get(k) || ''));
        body.append('marketing_consent', f.get('marketing_consent') ? 1 : 0);
        const key = [...body.values()].join('|');
        if (key === captured || !(checkoutForm.email.checkValidity() && f.get('email')) && (f.get('phone') || '').length < 10) return;
        captured = key;
        fetch(@json(route('checkout.capture')), {method: 'POST', body, headers: {'Accept': 'application/json'}, keepalive: true}).catch(() => {});
    };
    ['email', 'phone', 'marketing_consent'].forEach(n => checkoutForm[n]?.addEventListener('change', capture));
    document.addEventListener('visibilitychange', () => document.visibilityState === 'hidden' && capture());
</script>
@endsection
