{{-- Account home (AccountController::dashboard): $user, $stats, $recentOrders, $suggestedTools (ToolService::suggestedFor). --}}
@extends('layouts.account')
@section('title', __('account.dashboard.title'))
@section('acc_title', __('account.dashboard.welcome', ['name' => $user->name]))
@section('acc_key', 'home')

@section('acc_hero')
    <div class="astat">
        <a href="{{ route('account.orders') }}"><x-ico n="receipt"/><span><b>{{ bn_digits($stats['orders']) }}</b>{{ __('store.acc.stat_orders') }}</span></a>
        <a href="{{ route('account.downloads') }}"><x-ico n="dl"/><span><b>{{ bn_digits($stats['downloads']) }}</b>{{ __('store.acc.stat_downloads') }}</span></a>
        @if ($stats['wishlist'] !== null)
            <a href="{{ route('account.wishlist') }}"><x-ico n="heart"/><span><b>{{ bn_digits($stats['wishlist']) }}</b>{{ __('store.acc.stat_wishlist') }}</span></a>
        @endif
    </div>
@endsection

@section('acc_body')
    @if (! empty($suggestedTools))
        {{-- Tools promotion: always shown, styled as a highlighted ad block --}}
        <section class="tpromo" aria-labelledby="tpromo-h">
            <div class="tpromo-h">
                <span class="tpromo-k"><x-ico n="sparkles"/>{{ __('tools.promo.kicker') }}</span>
                <h2 id="tpromo-h">{{ __('tools.promo.title') }}</h2>
                <p>{{ __('tools.promo.text') }}</p>
            </div>
            <div class="tpromo-g">
                @foreach ($suggestedTools as $card)
                    @php($badge = \App\Services\Tools\ToolService::badge($card))
                    <a class="mtool" href="{{ route('tools.show', $card['slug']) }}">
                        <span class="mti">@include('partials.store.tool-icon', ['card' => $card])</span>
                        <span class="mtx"><b>{{ t($card['name']) }}</b><small>{{ $card['related'] ? __('tools.promo.related') : (\Illuminate\Support\Str::limit(t($card['summary']) ?: __('tools.promo.popular'), 64)) }}</small></span>
                        <span @class(['tbdg', 't-'.$badge])>{{ __('tools.badge.'.$badge) }}</span>
                    </a>
                @endforeach
            </div>
            <a class="btn tpromo-cta" href="{{ route('tools.index') }}">{{ __('tools.promo.cta') }}<x-ico n="arrow"/></a>
        </section>
    @endif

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
