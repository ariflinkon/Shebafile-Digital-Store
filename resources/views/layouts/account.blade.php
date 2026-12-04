{{-- Customer area: page hero + side menu. Pages set @section('acc_title'), optional @section('acc_hero')
     (extra hero content), @section('acc_key') (active menu item) and @section('acc_body'). --}}
@extends('layouts.app')
@section('noindex', '1')

@php
    $accKey = trim($__env->yieldContent('acc_key')) ?: 'home';
    $menu = array_filter([
        'home' => ['account.dashboard', 'home'],
        'courses' => ['account.courses', 'course'],
        'downloads' => ['account.downloads', 'dl'],
        'licenses' => ['account.licenses', 'key'],
        'orders' => ['account.orders', 'receipt'],
        'wishlist' => feature('wishlist') ? ['account.wishlist', 'heart'] : null,
        'gift_cards' => feature('gift_cards') && Route::has('account.gift-cards') ? ['account.gift-cards', 'gift'] : null,
        'tickets' => Route::has('account.tickets') ? ['account.tickets', 'chat'] : null,
        'affiliate' => feature('affiliates') && Route::has('affiliate.dashboard') ? ['affiliate.dashboard', 'coins'] : null,
        'profile' => ['account.profile', 'gear'],
    ]);
@endphp

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb">
            <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
            @if ($accKey !== 'home')<a href="{{ route('account.dashboard') }}">{{ __('account.dashboard.title') }}</a><x-ico n="right"/>@endif
            <span>@yield('acc_title')</span>
        </nav>
        <h1 class="acch">@yield('acc_title')</h1>
        @yield('acc_hero')
    </div>
</section>
<section class="band coband">
    <div class="wrap acc">
        <nav class="anav" aria-label="{{ __('account.dashboard.title') }}">
            @foreach ($menu as $key => [$route, $icon])
                <a href="{{ route($route) }}" @class(['on' => $key === $accKey]) @if ($key === $accKey) aria-current="page" @endif><x-ico n="{{ $icon }}" class="two"/>{{ __('store.acc.'.$key) }}</a>
            @endforeach
            <form method="post" action="{{ route('logout') }}">@csrf
                <button type="submit"><x-ico n="out" class="two"/>{{ __('store.acc.logout') }}</button>
            </form>
        </nav>
        <div class="accb">
            @if (session('status'))<div class="alert ok" role="status">{{ session('status') }}</div>@endif
            @include('partials.errors')
            @yield('acc_body')
        </div>
    </div>
</section>
@endsection
