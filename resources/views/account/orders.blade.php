{{-- Order history (AccountController::orders): $orders (paginator). --}}
@extends('layouts.account')
@section('title', __('account.orders.title'))
@section('acc_title', __('account.orders.title'))
@section('acc_key', 'orders')

@section('acc_body')
    @include('account.partials.orders-table', ['orders' => $orders])
    {{ $orders->links('partials.store.pager') }}
@endsection
