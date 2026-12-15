{{-- Thank-you / order status page (CheckoutController::received): $order, $key, $entitlements. --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@section('title', __('checkout.received.order', ['number' => $order->number]))
@section('noindex', '1')

@php
    $paid = $order->isPaid();
    [$icon, $title, $text] = match (true) {
        $paid => ['check', __('checkout.received.paid_title'), __('checkout.received.paid_text', ['email' => $order->customer_email])],
        $order->status === 'on_hold' => ['clock', __('checkout.received.on_hold_title'), __('checkout.received.on_hold_text')],
        $order->status === 'cancelled' => ['x', __('checkout.received.cancelled_title'), null],
        $order->status === 'failed' => ['warn', __('checkout.received.failed_title'), null],
        default => ['clock', __('checkout.received.pending_title'), __('checkout.received.pending_text')],
    };
    $boughtIds = $order->items->pluck('product_id')->all();
    // Next step for the buyer: upsells / cross-sells set on the bought products first, then popular products.
    $upsells = $paid ? \App\Models\Product::query()->live()->whereNotIn('products.id', $boughtIds)
        ->whereIn('products.id', \Illuminate\Support\Facades\DB::table('product_relations')->whereIn('product_id', $boughtIds)
            ->whereIn('type', ['upsell', 'cross_sell'])->orderBy('sort')->pluck('related_product_id'))
        ->with('categories')->limit(4)->get() : collect();
    $more = $paid ? $upsells->concat(Storefront::productsByIds(array_slice(array_values(array_diff(Storefront::home()['tabs']['popular'] ?? [], $boughtIds, $upsells->pluck('id')->all())), 0, 4 - $upsells->count()))) : collect();
@endphp

@push('head')
    @if ($order->status === 'pending')<meta http-equiv="refresh" content="6">@endif
@endpush

@section('content')
<section class="ph dots tyh">
    <div class="wrap">
        <div @class(['seal', 'wait' => ! $paid && in_array($order->status, ['pending', 'on_hold'], true), 'bad' => in_array($order->status, ['failed', 'cancelled'], true)])><x-ico n="{{ $icon }}"/></div>
        <h1>{{ $title }}</h1>
        @if ($text)<p class="sub">{{ $text }}</p>@endif
        <div class="oid">
            <span>{{ __('checkout.received.order', ['number' => '']) }}<b>{{ $order->number }}</b></span>
            <span>{{ __('checkout.total') }} <b>{{ money($order->total, 'BDT', false) }}</b></span>
        </div>
    </div>
</section>

<section class="band coband">
    <div class="wrap">
        @include('partials.store.steps', ['step' => $paid ? 4 : 3])
        @include('partials.errors')

        @if ($paid)
            @include('shop.partials.entitlements', ['entitlements' => $entitlements])
            @if (filled($order->meta['tool'] ?? null) && Route::has('tools.show'))
                <a class="btn mt-s" href="{{ route('tools.show', $order->meta['tool']) }}"><x-ico n="unlock"/>{{ __('tools.opened') }}: {{ __('tools.open') }}</a>
            @endif
            @php($credentials = app(\App\Services\Auth\OrderCredentials::class))
            @if ($order->user && ! auth('web')->check() && $credentials->canSetPassword($order, false))
                @php($defaultPassword = $credentials->defaultPassword($order))
                {{-- Set a password right here: no e-mail check and no old password, the signed order link is the proof. --}}
                <div class="claim claim-pw" id="set-password">
                    <x-ico n="user" class="two"/>
                    <div>
                        <b>{{ __('store.flow.claim_title') }}</b>
                        <p class="muted">{{ __('checkout.received.claim_account') }}</p>
                        @if ($defaultPassword)
                            <dl class="creds">
                                <div><dt>{{ __('account.set_password.username') }}</dt><dd><span>{{ $order->user->email }}</span>
                                    <button type="button" class="cpy" data-copy="{{ $order->user->email }}" data-done="{{ __('store.copied') }}" aria-label="{{ __('store.copy') }}: {{ __('account.set_password.username') }}"><x-ico n="copy"/>{{ __('store.copy') }}</button></dd></div>
                                <div><dt>{{ __('account.set_password.default') }}</dt><dd><code>{{ $defaultPassword }}</code>
                                    <button type="button" class="cpy" data-copy="{{ $defaultPassword }}" data-done="{{ __('store.copied') }}" aria-label="{{ __('store.copy') }}: {{ __('account.set_password.default') }}"><x-ico n="copy"/>{{ __('store.copy') }}</button></dd></div>
                            </dl>
                            <p class="muted small mt-s">{{ __('checkout.received.claim_skip') }}</p>
                        @endif
                        <form method="post" action="{{ $credentials->setPasswordUrl($order) }}" class="setpw-in" data-once>
                            @csrf
                            <input type="email" value="{{ $order->user->email }}" autocomplete="username" hidden readonly>
                            <div class="fld">
                                <label class="l" for="rp-password">{{ __('account.profile.new_password') }}</label>
                                <input class="f" id="rp-password" type="password" name="password" required minlength="8" autocomplete="new-password">
                            </div>
                            <div class="fld">
                                <label class="l" for="rp-password2">{{ __('account.register.password_confirmation') }}</label>
                                <input class="f" id="rp-password2" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
                            </div>
                            <button class="btn" type="submit"><x-ico n="lock"/>{{ __('account.set_password.inline_submit') }}</button>
                            <small class="muted">{{ __('account.set_password.rule') }}</small>
                        </form>
                    </div>
                </div>
            @endif
        @endif

        <div class="osum">
            <h2>{{ __('store.flow.summary') }}</h2>
            <div class="pnl"><div>
                @foreach ($order->items as $item)
                    <div class="tot"><div><span>{{ $item->name }}@if ($item->quantity > 1) × {{ bn_digits($item->quantity) }}@endif</span><span class="num">{{ money($item->total, 'BDT', false) }}</span></div></div>
                @endforeach
                <div class="tot">
                    @if ((float) $order->discount_total > 0)<div class="dc"><span>{{ __('checkout.discount') }}</span><span class="num">− {{ money($order->discount_total, 'BDT', false) }}</span></div>@endif
                    <div class="gt"><span>{{ __('checkout.total') }}</span><span class="num">{{ money($order->total, 'BDT', false) }}</span></div>
                </div>
                @if ($order->isPayable())
                    <form method="post" action="{{ route('order.pay', $order->number) }}" class="mt-s" data-once>@csrf
                        <input type="hidden" name="key" value="{{ $key }}">
                        <button class="btn wide xl" type="submit"><x-ico n="lock"/>{{ __('checkout.received.pay_again') }}</button>
                    </form>
                @endif
                @if (Route::has('order.invoice') && $order->order_key)<a class="lk mt-s" href="{{ route('order.invoice', [$order, 'key' => $order->order_key]) }}" target="_blank" rel="noopener"><x-ico n="receipt"/>{{ __('store.acc.invoice') }}</a>@endif
            </div></div>
        </div>

        @if ($more->isNotEmpty())
            <h2 class="tyup">{{ $upsells->isNotEmpty() ? __('store.flow.next_step') : __('store.flow.more') }}</h2>
            <div class="grid">@foreach ($more as $p)<x-product-card :product="$p"/>@endforeach</div>
        @endif
    </div>
</section>
@endsection
