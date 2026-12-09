{{-- Account home (AccountController::dashboard): $user, $stats, $recentOrders. --}}
@extends('layouts.account')
@section('title', __('account.dashboard.title'))
@section('acc_title', __('account.dashboard.welcome', ['name' => $user->name]))
@section('acc_key', 'home')

@section('acc_hero')
    <div class="astat">
        <a href="{{ route('account.orders') }}"><x-ico n="receipt"/><span><b>{{ bn_digits($stats['orders']) }}</b>{{ __('store.acc.stat_orders') }}</span></a>
        <a href="{{ route('account.downloads') }}"><x-ico n="dl"/><span><b>{{ bn_digits($stats['downloads']) }}</b>{{ __('store.acc.stat_downloads') }}</span></a>
        <a href="{{ route('account.licenses') }}"><x-ico n="key"/><span><b>{{ bn_digits($stats['licenses']) }}</b>{{ __('store.acc.stat_licenses') }}</span></a>
        @if ($stats['wishlist'] !== null)
            <a href="{{ route('account.wishlist') }}"><x-ico n="heart"/><span><b>{{ bn_digits($stats['wishlist']) }}</b>{{ __('store.acc.stat_wishlist') }}</span></a>
        @endif
    </div>
@endsection

@section('acc_body')
    <div class="ap">
        <h2><x-ico n="receipt" class="two"/>{{ __('store.acc.recent_orders') }}</h2>
        @include('account.partials.orders-table', ['orders' => $recentOrders])
        @if ($recentOrders->count() >= 5)<p class="mt-s"><a class="lk" href="{{ route('account.orders') }}">{{ __('store.acc.all_orders') }} <x-ico n="arrow"/></a></p>@endif
    </div>

    @if (Route::has('support.create'))
        <div class="claim">
            <x-ico n="head" class="two"/>
            <div><b>{{ __('store.acc.help_title') }}</b><p class="muted">{{ __('store.acc.help_text') }}</p></div>
            <a class="btn" href="{{ route('support.create') }}">{{ __('store.acc.help_cta') }}</a>
        </div>
    @endif
@endsection
