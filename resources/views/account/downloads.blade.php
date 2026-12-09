{{-- Everything the customer owns (AccountController::downloads): $entitlements. --}}
@extends('layouts.account')
@section('title', __('account.dashboard.downloads'))
@section('acc_title', __('store.acc.downloads'))
@section('acc_key', 'downloads')

@section('acc_body')
    @include('shop.partials.entitlements', ['entitlements' => $entitlements, 'showOrder' => true])
@endsection
