{{-- Affiliate dashboard (approved affiliates): $affiliate, $program, $stats, $commissions, $payouts, $coupons, $methods, $canRequestPayout. --}}
@extends('layouts.account')
@section('title', __('store.af.title'))
@section('acc_title', __('store.af.title'))
@section('acc_key', 'affiliate')
@php
    $bdt = fn ($v) => money($v, 'BDT', false);
    $details = $affiliate->payout_details ?? [];
    $current = ['method' => $affiliate->payout_method, 'account' => $details['account'] ?? '', 'name' => $details['name'] ?? ''];
    $cpill = fn ($s) => match ($s) { 'approved' => 'p-ok', 'paid' => 'p-ok', 'rejected', 'cancelled' => 'p-no', default => 'p-wait' };
@endphp

@section('acc_hero')
    <div class="astat">
        <a href="#commissions"><x-ico n="cursor"/><span><b>{{ bn_digits(number_format($stats['clicks'])) }}</b>{{ __('store.af.clicks') }}</span></a>
        <a href="#commissions"><x-ico n="cart"/><span><b>{{ bn_digits($stats['orders']) }}</b>{{ __('store.af.orders') }} · {{ bn_digits($stats['conversion']) }}%</span></a>
        <a href="#commissions"><x-ico n="clock"/><span><b>{{ $bdt($stats['pending']) }}</b>{{ __('store.af.pending') }}</span></a>
        <a href="#payout"><x-ico n="coins"/><span><b>{{ $bdt($stats['balance']) }}</b>{{ __('store.af.balance') }}</span></a>
    </div>
@endsection

@section('acc_body')
    <div class="pnl">
        <h3><x-ico n="cursor" class="two"/>{{ __('store.af.your_link') }}</h3>
        <div>
            <div class="afl">
                <input class="f" value="{{ $affiliate->link('/') }}" readonly aria-label="{{ __('store.af.your_link') }}" onfocus="this.select()">
                <button class="btn" type="button" data-copy="{{ $affiliate->link('/') }}" data-done="{{ __('store.copied') }}"><x-ico n="copy"/>{{ __('store.copy') }}</button>
            </div>
            <p class="muted small mt-xs">{{ __('store.af.code_line', ['code' => $affiliate->code, 'rate' => bn_digits(rtrim(rtrim(number_format($affiliate->rate(), 2, '.', ''), '0'), '.')), 'days' => bn_digits($program['cookie_days'])]) }}</p>
            <h4 class="sub-h">{{ __('store.af.link_builder') }}</h4>
            <div class="afl" data-reflink="{{ $affiliate->code }}" data-base="{{ url('/') }}">
                <input class="f" type="url" placeholder="{{ url('/shop') }}" aria-label="{{ __('store.af.link_builder') }}">
                <button class="btn lt" type="button" data-copy="" data-done="{{ __('store.copied') }}" disabled><x-ico n="copy"/>{{ __('store.copy') }}</button>
            </div>
            <output class="afout small" aria-live="polite"></output>
        </div>
    </div>

    @if ($coupons->isNotEmpty())
        <div class="pnl">
            <h3><x-ico n="tag" class="two"/>{{ __('store.af.coupons') }}</h3>
            <div class="afcp">
                @foreach ($coupons as $coupon)
                    <div>
                        <code>{{ $coupon->code }}</code>
                        <span>{{ __('store.af.coupon_off', ['amount' => $coupon->type === 'percent' ? bn_digits((float) $coupon->amount).'%' : $bdt($coupon->amount)]) }}</span>
                        <button class="lk" type="button" data-copy="{{ $coupon->code }}" data-done="{{ __('store.copied') }}"><x-ico n="copy"/>{{ __('store.copy') }}</button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="pnl" id="commissions">
        <h3><x-ico n="chart" class="two"/>{{ __('store.af.commissions') }}</h3>
        <div>
            @if ($commissions->isEmpty())
                <div class="empty"><x-ico n="chart" class="two"/><p>{{ __('store.af.no_commissions') }}</p></div>
            @else
                <div class="tbl">
                    <table class="stack">
                        <thead><tr><th>{{ __('store.af.order') }}</th><th>{{ __('store.af.date') }}</th><th>{{ __('store.af.amount') }}</th><th>{{ __('store.af.status') }}</th></tr></thead>
                        <tbody>
                            @foreach ($commissions as $c)
                                <tr>
                                    <td data-l="{{ __('store.af.order') }}" class="n"><b>{{ $c->order?->number ?? '—' }}</b></td>
                                    <td data-l="{{ __('store.af.date') }}" class="n">{{ bn_digits($c->created_at->translatedFormat('j M Y')) }}</td>
                                    <td data-l="{{ __('store.af.amount') }}" class="n"><b @class(['neg' => $c->amount < 0])>{{ $bdt($c->amount) }}</b></td>
                                    <td data-l="{{ __('store.af.status') }}"><span class="pill {{ $cpill($c->status) }}">{{ __('affiliates.commission_statuses.'.$c->status) }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $commissions->links('partials.store.pager') }}
            @endif
        </div>
    </div>

    <div class="pnl" id="payout">
        <h3><x-ico n="coins" class="two"/>{{ __('store.af.payouts') }}</h3>
        <div>
            <div class="afpay">
                <div>
                    <span class="muted small">{{ __('store.af.balance') }}</span>
                    <b>{{ $bdt($stats['balance']) }}</b>
                    <span class="muted small">{{ __('store.af.paid') }}: {{ $bdt($stats['paid']) }}</span>
                </div>
                <form method="post" action="{{ route('affiliate.payout') }}" data-once>
                    @csrf
                    <button class="btn" type="submit" @disabled(! $canRequestPayout)><x-ico n="coins"/>{{ __('store.af.request') }}</button>
                </form>
            </div>
            @error('payout')<p class="alert">{{ $message }}</p>@enderror
            @unless ($canRequestPayout)<p class="muted small mb">{{ __('store.af.request_note', ['min' => $bdt($program['min_payout'])]) }}</p>@endunless
            @if ($payouts->isNotEmpty())
                <div class="tbl mb">
                    <table class="stack">
                        <thead><tr><th>{{ __('store.af.date') }}</th><th>{{ __('store.af.payout_method') }}</th><th>{{ __('store.af.amount') }}</th><th>{{ __('store.af.status') }}</th></tr></thead>
                        <tbody>
                            @foreach ($payouts as $p)
                                <tr>
                                    <td data-l="{{ __('store.af.date') }}" class="n">{{ bn_digits(($p->paid_at ?? $p->created_at)->translatedFormat('j M Y')) }}</td>
                                    <td data-l="{{ __('store.af.payout_method') }}">{{ __('affiliates.methods.'.$p->method) }}@if ($p->reference)<small class="muted"> · {{ $p->reference }}</small>@endif</td>
                                    <td data-l="{{ __('store.af.amount') }}" class="n"><b>{{ $bdt($p->amount) }}</b></td>
                                    <td data-l="{{ __('store.af.status') }}"><span class="pill {{ $cpill($p->status) }}">{{ __('affiliates.payout_statuses.'.$p->status) }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <details class="gsend" @if ($errors->hasAny(['payout_method', 'payout_account', 'payout_name']) || ! $affiliate->payout_method) open @endif>
                <summary class="lk"><x-ico n="gear"/>{{ __('store.af.payout_details') }}@if ($affiliate->payout_method)<span class="muted"> · {{ __('affiliates.methods.'.$affiliate->payout_method) }}</span>@endif</summary>
                <form method="post" action="{{ route('affiliate.payout-details') }}" data-once>
                    @csrf @method('PUT')
                    @include('affiliate.partials.payout-fields', ['current' => $current, 'required' => true])
                    <button class="btn sm" type="submit">{{ __('store.af.save') }}</button>
                </form>
            </details>
        </div>
    </div>
@endsection
