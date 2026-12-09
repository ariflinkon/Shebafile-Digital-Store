{{-- Affiliate program sign-up (AffiliateController::dashboard when not active): $affiliate (nullable), $program, $methods. --}}
@extends('layouts.account')
@section('title', __('store.af.title'))
@section('acc_title', __('store.af.title'))
@section('acc_key', 'affiliate')
@php
    $rate = bn_digits(rtrim(rtrim(number_format($program['rate'], 2, '.', ''), '0'), '.'));
    $min = money($program['min_payout'], 'BDT', false);
@endphp
@section('acc_hero')<p class="sub">{{ __('store.af.pitch', ['rate' => $rate]) }}</p>@endsection

@section('acc_body')
    @if ($affiliate)
        @php($state = $affiliate->status)
        <div @class(['afstate', 'pnl', 'wait' => $state === 'pending', 'bad' => $state !== 'pending'])>
            <div>
                <x-ico n="{{ $state === 'pending' ? 'clock' : 'warn' }}" class="two"/>
                <div>
                    <h3>{{ $state === 'pending' ? __('store.af.pending_title') : __('affiliates.statuses.'.$state) }}</h3>
                    <p class="muted">{{ __('store.af.'.$state.'_text') }}</p>
                    @if ($state !== 'pending')<a class="lk mt-xs" href="{{ route('support.create') }}">{{ __('content.help.contact') }}<x-ico n="arrow"/></a>@endif
                </div>
            </div>
        </div>
    @endif

    <div class="afkpi">
        <div><x-ico n="percent" class="two"/><b>{{ $rate }}%</b><span>{{ __('store.af.rate') }}</span></div>
        <div><x-ico n="clock" class="two"/><b>{{ __('store.af.days', ['count' => bn_digits($program['cookie_days'])]) }}</b><span>{{ __('store.af.cookie') }}</span></div>
        <div><x-ico n="coins" class="two"/><b>{{ $min }}</b><span>{{ __('store.af.min') }}</span></div>
    </div>

    <div class="pnl">
        <h3>{{ __('store.af.how') }}</h3>
        <div>
            <ol class="afsteps">
                <li><b>{{ bn_digits(1) }}</b><span>{{ __('store.af.step1') }}</span></li>
                <li><b>{{ bn_digits(2) }}</b><span>{{ __('store.af.step2') }}</span></li>
                <li><b>{{ bn_digits(3) }}</b><span>{{ __('store.af.step3', ['rate' => $rate, 'days' => bn_digits($program['cookie_days'])]) }}</span></li>
                <li><b>{{ bn_digits(4) }}</b><span>{{ __('store.af.step4', ['min' => $min]) }}</span></li>
            </ol>
        </div>
    </div>

    @if (! $affiliate)
        <form class="pnl" method="post" action="{{ route('affiliate.apply') }}" data-once>
            <h3><x-ico n="pen" class="two"/>{{ __('store.af.apply') }}</h3>
            <div>
                @csrf
                <div class="fld"><label class="l" for="website">{{ __('store.af.website') }}</label><input class="f" id="website" name="website" value="{{ old('website') }}" maxlength="255" placeholder="https://facebook.com/…"></div>
                <div class="fld"><label class="l" for="promotion_plan">{{ __('store.af.plan') }}</label><textarea class="f" id="promotion_plan" name="promotion_plan" rows="4" required minlength="10" maxlength="2000" placeholder="{{ __('store.af.plan_ph') }}">{{ old('promotion_plan') }}</textarea></div>
                <h4 class="sub-h">{{ __('store.af.payout_details') }} <small class="muted">({{ __('store.af.optional') }})</small></h4>
                @include('affiliate.partials.payout-fields', ['current' => null])
                @if ($program['terms_url'])
                    <label class="ck mb"><input type="checkbox" name="terms" value="1" required @checked(old('terms'))><span>{!! __('store.af.terms', ['link' => '<a class="lk" href="'.e($program['terms_url']).'" target="_blank" rel="noopener">'.e(__('store.af.terms_link')).'</a>']) !!}</span></label>
                @endif
                <button class="btn xl" type="submit">{{ __('store.af.apply') }}<x-ico n="arrow"/></button>
            </div>
        </form>
    @endif
@endsection
