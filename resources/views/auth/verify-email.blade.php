@extends('layouts.auth')
@section('title', __('account.verify.action'))

@section('auth_body')
    <div class="vmail"><x-ico n="mail" class="two"/></div>
    <h1 class="ah">{{ __('store.auth.verify_title') }}</h1>
    <p class="muted mb">{{ __('account.verify.notice') }}</p>
    <form method="post" action="{{ route('verification.send') }}" data-once>
        @csrf
        <button class="btn wide" type="submit">{{ __('account.verify.action') }}</button>
    </form>
    <form method="post" action="{{ route('logout') }}" class="mt-s">@csrf
        <button class="lk small" type="submit" style="border:0;background:none;padding:0;cursor:pointer">{{ __('store.acc.logout') }}</button>
    </form>
@endsection
