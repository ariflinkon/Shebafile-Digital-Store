{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('account.orders.title'))
@section('content')
<div class="card wide">
    <p><a href="{{ route('account.dashboard') }}">← {{ __('account.dashboard.title') }}</a></p>
    <h1>{{ __('account.orders.title') }}</h1>
    @if ($orders->isEmpty())
        <p class="muted">{{ __('account.orders.empty') }}</p>
    @else
        <table style="width:100%;border-collapse:collapse">
            <thead><tr style="text-align:start"><th style="text-align:start">#</th><th style="text-align:start">{{ __('account.orders.date') }}</th><th style="text-align:start">{{ __('account.orders.status') }}</th><th style="text-align:end">{{ __('checkout.total') }}</th></tr></thead>
            @foreach ($orders as $order)
                <tr style="border-top:1px solid #eee">
                    <td style="padding:8px 0"><a href="{{ route('account.orders.show', $order->number) }}">{{ $order->number }}</a>
                        <div class="muted">{{ $order->items->pluck('name')->join(', ') }}</div></td>
                    <td>{{ $order->created_at->translatedFormat('j M Y') }}</td>
                    <td>{{ __('account.orders.statuses.'.$order->status) }}</td>
                    <td style="text-align:end">{{ money($order->total, 'BDT', false) }}</td>
                </tr>
            @endforeach
        </table>
        {{ $orders->links() }}
    @endif
</div>
@endsection
