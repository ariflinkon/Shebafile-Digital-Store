{{-- Built-in tool: land-converter (maths in public/store/tools.js). --}}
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
