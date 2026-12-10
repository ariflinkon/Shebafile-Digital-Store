{{-- One free tool (ToolController::show): $tool slug, $tax = config('shebafile.tax'). Maths in public/store/tools.js. --}}
@extends('layouts.app')
@php($info = __('store.tools.list')[$tool])
@section('title', $info['name'])
@section('description', $info['text'])

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb"><a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/><a href="{{ route('tools.index') }}">{{ __('store.tools.menu') }}</a><x-ico n="right"/><span>{{ $info['name'] }}</span></nav>
        <h1>{{ $info['name'] }}</h1>
        <p class="sub">{{ $info['text'] }}</p>
    </div>
</section>

<section class="band">
    <div class="wrap">
        <div class="tool" data-tool="{{ $tool }}" data-locale="{{ app()->getLocale() }}">
            @switch($tool)
                @case('land-converter')
                    @php($units = ['decimal' => 435.6, 'katha' => 720, 'bigha' => 14400, 'acre' => 43560, 'sqft' => 1, 'sqm' => 10.7639104, 'ojutangsho' => 4.356, 'chhotak' => 45, 'hectare' => 107639.104, 'sqhat' => 2.25])
                    <div class="tgrid">
                        <div class="fld"><label class="l" for="t-val">{{ __('store.tools.land.value') }}</label><input class="f" id="t-val" type="number" min="0" step="any" value="1" inputmode="decimal"></div>
                        <div class="fld"><label class="l" for="t-unit">{{ __('store.tools.land.from') }}</label>
                            <select class="f" id="t-unit">@foreach ($units as $key => $sqft)<option value="{{ $key }}" data-sqft="{{ $sqft }}">{{ __('store.tools.land_units.'.$key) }}</option>@endforeach</select></div>
                    </div>
                    <span class="l">{{ __('store.tools.land.results') }}</span>
                    <div class="tres" id="t-out">
                        @foreach ($units as $key => $sqft)<div data-unit="{{ $key }}" data-sqft="{{ $sqft }}"><b>–</b><span>{{ __('store.tools.land_units.'.$key) }}</span></div>@endforeach
                    </div>
                    <p class="tnote"><x-ico n="info"/>{{ __('store.tools.land.note') }}</p>
                    @break

                @case('income-tax')
                    <div class="tgrid">
                        <div class="fld"><label class="l" for="t-inc">{{ __('store.tools.tax.income') }}</label><input class="f" id="t-inc" type="number" min="0" step="1000" value="600000" inputmode="numeric"></div>
                        <div class="fld"><label class="l" for="t-who">{{ __('store.tools.tax.who') }}</label>
                            <select class="f" id="t-who">@foreach ($tax['free'] as $who => $limit)<option value="{{ $who }}" data-free="{{ $limit }}">{{ __('store.tools.tax_who.'.$who) }} ({{ money($limit, 'BDT', false) }})</option>@endforeach</select></div>
                    </div>
                    <p class="mute">{{ __('store.tools.tax.year') }}</p>
                    <div class="tsum"><div><span>{{ __('store.tools.tax.total') }}</span><b id="t-total">–</b></div><div><span>{{ __('store.tools.tax.monthly') }}</span><b id="t-month">–</b></div></div>
                    <table class="ttab" id="t-slabs" data-slabs='@json($tax['slabs'])' data-min="{{ $tax['minimum'] }}"
                           data-l-free="{{ __('store.tools.tax.free') }}" data-l-rest="{{ __('store.tools.tax.rest') }}">
                        <thead><tr><th>{{ __('store.tools.tax.slab') }}</th><th>{{ __('store.tools.tax.rate') }}</th><th>{{ __('store.tools.tax.tax') }}</th></tr></thead>
                        <tbody></tbody>
                    </table>
                    <p class="tnote"><x-ico n="info"/>{{ __('store.tools.tax.min') }}</p>
                    @break

                @case('age-calculator')
                    <div class="tgrid">
                        <div class="fld"><label class="l" for="t-dob">{{ __('store.tools.age.dob') }}</label><input class="f" id="t-dob" type="date" max="{{ now()->toDateString() }}"></div>
                        <div class="fld"><label class="l" for="t-on">{{ __('store.tools.age.on') }}</label><input class="f" id="t-on" type="date" value="{{ now()->toDateString() }}"></div>
                    </div>
                    <div class="tsum" id="t-age" data-result="{{ __('store.tools.age.result') }}" data-days="{{ __('store.tools.age.total_days') }}" data-next="{{ __('store.tools.age.next') }}">
                        <div><b id="t-age-main">–</b><span id="t-age-sub"></span></div>
                    </div>
                    @break

                @case('taka-in-words')
                    <div class="fld"><label class="l" for="t-amt">{{ __('store.tools.words.amount') }}</label><input class="f" id="t-amt" type="number" min="0" step="0.01" value="125050.50" inputmode="decimal"></div>
                    @foreach (['bn', 'en'] as $lang)
                        <div class="tword"><span class="l">{{ __('store.tools.words.'.$lang) }}</span><p id="t-w-{{ $lang }}">–</p>
                            <button type="button" class="btn sm out" data-copy="#t-w-{{ $lang }}" data-done="{{ __('store.tools.words.copied') }}"><x-ico n="copy"/>{{ __('store.tools.words.copy') }}</button></div>
                    @endforeach
                    @break
            @endswitch
            <p class="tnote"><x-ico n="warn"/>{{ __('store.tools.note') }}</p>
        </div>

        <h2 class="sec-h">{{ __('store.tools.others') }}</h2>
        @include('tools.cards', ['except' => $tool])
    </div>
</section>
@endsection

@push('scripts')
    <script src="{{ \App\Support\Storefront::asset('tools.js') }}" defer></script>
@endpush
