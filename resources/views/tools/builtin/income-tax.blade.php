{{-- Built-in tool: income-tax (maths in public/store/tools.js). --}}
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
