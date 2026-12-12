{{-- Sign-in pages: form on the left, photo panel on the right. Pages set @section('auth_tabs') (login|register|none) and @section('auth_body'). --}}
@extends('layouts.app')
@section('noindex', '1')
@php($tab = trim($__env->yieldContent('auth_tabs')))

@section('content')
<section class="band authband">
    <div class="wrap">
        <div class="auth">
            <div class="fm">
                @if (in_array($tab, ['login', 'register'], true))
                    <nav class="atabs">
                        <a href="{{ route('login') }}" @class(['on' => $tab === 'login'])>{{ __('account.login.title') }}</a>
                        <a href="{{ route('register') }}" @class(['on' => $tab === 'register'])>{{ __('store.auth.new_account') }}</a>
                    </nav>
                @endif
                @if (session('status'))<div class="alert ok" role="status">{{ session('status') }}</div>@endif
                @include('partials.errors')
                @yield('auth_body')
            </div>
            <div class="aside">
                <img src="/store/img/photos/auth.webp" alt="" width="900" height="1100" loading="lazy" decoding="async">
                <h2>{{ __('store.auth.aside_title') }}</h2>
                <ul>
                    <li><x-ico n="dl"/>{{ __('store.auth.aside_1') }}</li>
                    <li><x-ico n="course"/>{{ __('store.auth.aside_2') }}</li>
                    <li><x-ico n="receipt"/>{{ __('store.auth.aside_3') }}</li>
                    <li><x-ico n="calc"/>{{ __('store.auth.aside_4') }}</li>
                </ul>
            </div>
        </div>
    </div>
</section>
@endsection
