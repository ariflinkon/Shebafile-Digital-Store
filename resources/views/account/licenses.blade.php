{{-- Licence keys (AccountController::licenses): $licenses (with product, order, activations_count). --}}
@extends('layouts.account')
@section('title', __('account.dashboard.licenses'))
@section('acc_title', __('store.acc.licenses'))
@section('acc_key', 'licenses')

@section('acc_body')
    @forelse ($licenses as $license)
        <div class="lic">
            <div>
                <b>{{ t($license->product?->name) }}</b><br>
                <code>{{ $license->key }}</code>
                <div class="muted small">
                    <span class="pill {{ $license->state() === 'active' ? 'p-ok' : 'p-no' }}">{{ __('delivery.license_state.'.$license->state()) }}</span>
                    · {{ __('account.licenses.activations', ['used' => bn_digits($license->activations_count), 'limit' => $license->activation_limit ? bn_digits($license->activation_limit) : '∞']) }}
                    · {{ $license->expires_at ? __('delivery.available_until', ['date' => bn_digits($license->expires_at->translatedFormat('j F Y'))]) : __('delivery.lifetime') }}
                    @if ($license->order) · <a class="lk" href="{{ route('account.orders.show', $license->order->number) }}">#{{ $license->order->number }}</a>@endif
                </div>
            </div>
            <button type="button" class="btn out sm" data-copy="{{ $license->key }}" data-done="{{ __('store.copied') }}"><x-ico n="copy"/>{{ __('store.copy') }}</button>
        </div>
    @empty
        <div class="empty"><x-ico n="key" class="two"/><p>{{ __('account.licenses.empty') }}</p></div>
    @endforelse
@endsection
