{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('account.dashboard.licenses'))
@section('content')
<div class="card wide">
    <p><a href="{{ route('account.dashboard') }}">← {{ __('account.dashboard.title') }}</a></p>
    <h1>{{ __('account.dashboard.licenses') }}</h1>
    @forelse ($licenses as $license)
        <div class="tile" style="margin-top:12px;background:#faf7fd">
            <strong>{{ t($license->product?->name) }}</strong>
            <div><code style="user-select:all">{{ $license->key }}</code></div>
            <div class="muted">
                {{ __('delivery.license_state.'.$license->state()) }}
                · {{ __('account.licenses.activations', ['used' => $license->activations_count, 'limit' => $license->activation_limit ?? '∞']) }}
                · {{ $license->expires_at ? __('delivery.available_until', ['date' => $license->expires_at->translatedFormat('j F Y')]) : __('delivery.lifetime') }}
                @if ($license->order) · <a href="{{ route('account.orders.show', $license->order->number) }}">#{{ $license->order->number }}</a>@endif
            </div>
        </div>
    @empty
        <p class="muted">{{ __('account.licenses.empty') }}</p>
    @endforelse
</div>
@endsection
