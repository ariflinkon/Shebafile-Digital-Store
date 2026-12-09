{{-- A download link that cannot be used (refunded, expired, out of downloads, pre-order not released yet). DownloadController, 403. --}}
@extends('layouts.auth')
@section('title', __('delivery.blocked_title'))
@section('auth_tabs', 'none')
@php($product = $entitlement->product)
@php($release = $reason === 'preorder' && $product?->available_at?->isFuture() ? $product->available_at : null)

@section('auth_body')
    <div class="vmail"><x-ico n="{{ ['preorder' => 'clock', 'expired' => 'clock', 'limit' => 'dl'][$reason] ?? 'lock' }}" class="two"/></div>
    <h1 class="ah">{{ $reason === 'preorder' ? __('store.product.preorder') : __('delivery.blocked_title') }}</h1>
    <p class="muted mb">{{ __('delivery.blocked.'.$reason) }}</p>
    @if ($product)
        <div class="li stli">
            @include('partials.store.thumb', ['src' => \App\Support\Storefront::image($product, 96), 'type' => $product->type, 'w' => 56])
            <span><b>{{ t($product->name) }}</b>@if ($release)<small>{{ __('store.product.available_from', ['date' => app()->getLocale() === 'bn' ? bn_digits($release->locale('bn')->translatedFormat('j F Y')) : $release->format('j M Y')]) }}</small>@endif</span>
        </div>
    @endif
    <div class="row mt-s">
        <a class="btn" href="{{ route('account.downloads') }}"><x-ico n="dl"/>{{ __('store.acc.downloads') }}</a>
        @if ($reason !== 'preorder')<a class="btn out" href="{{ route('support.create') }}"><x-ico n="chat"/>{{ __('store.footer.contact') }}</a>@endif
    </div>
@endsection
