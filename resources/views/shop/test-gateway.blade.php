{{-- Development-only fake payment page (never available in production). --}}
@extends('layouts.app')
@section('title', 'Test payment')
@section('content')
<div class="card">
    <h1>Test payment</h1>
    <p>Order payment {{ $payment->merchant_transaction_id }}: <strong>{{ money($payment->amount, 'BDT', false) }}</strong></p>
    @foreach (['success' => 'Pay', 'failed' => 'Fail', 'cancelled' => 'Cancel'] as $status => $label)
        <form method="post" action="{{ route('payment.test.settle', $payment->merchant_transaction_id) }}">@csrf
            <input type="hidden" name="status" value="{{ $status }}">
            <button class="btn {{ $status === 'success' ? '' : 'outline' }}" type="submit">{{ $label }}</button>
        </form>
    @endforeach
</div>
@endsection
