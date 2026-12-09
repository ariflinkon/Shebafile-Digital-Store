{{-- Saved products (WishlistController::index): $products. --}}
@extends('layouts.account')
@section('title', __('store.acc.wishlist'))
@section('acc_title', __('store.acc.wishlist'))
@section('acc_key', 'wishlist')

@section('acc_body')
    @if ($products->isEmpty())
        <div class="empty"><x-ico n="heart" class="two"/><p>{{ __('store.acc.empty_wishlist') }}</p><a class="btn sm" href="{{ route('shop') }}">{{ __('checkout.continue_shopping') }}</a></div>
    @else
        <div class="grid g3">
            @foreach ($products as $product)<x-product-card :product="$product"/>@endforeach
        </div>
        @if (method_exists($products, 'links')){{ $products->links('partials.store.pager') }}@endif
    @endif
@endsection
