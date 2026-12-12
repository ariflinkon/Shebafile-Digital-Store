{{-- Built-in paid tool: house construction cost. Summary is free; the rates for the breakdown are only in the page when unlocked. --}}
@php
    $rates = ['standard' => $tool->setting('rate_standard'), 'good' => $tool->setting('rate_good'), 'premium' => $tool->setting('rate_premium')];
@endphp
<div class="tgrid">
    <div class="fld"><label class="l" for="t-area">{{ __('tools.cost.area') }}</label><input class="f" id="t-area" type="number" min="100" step="50" value="1200" inputmode="numeric"></div>
    <div class="fld"><label class="l" for="t-floors">{{ __('tools.cost.floors') }}</label><input class="f" id="t-floors" type="number" min="1" max="20" step="1" value="3" inputmode="numeric"></div>
    <div class="fld"><label class="l" for="t-quality">{{ __('tools.cost.quality') }}</label>
        <select class="f" id="t-quality">@foreach ($rates as $q => $rate)<option value="{{ $q }}" data-rate="{{ (float) $rate }}" @selected($q === 'good')>{{ __('tools.cost.q_'.$q) }} ({{ money($rate, 'BDT', false) }}/sqft)</option>@endforeach</select></div>
</div>
<div class="tsum">
    <div><span>{{ __('tools.cost.total') }}</span><b id="t-c-total">–</b></div>
    <div><span>{{ __('tools.cost.total_area') }}</span><b id="t-c-area">–</b></div>
    <div><span>{{ __('tools.cost.per_sqft') }}</span><b id="t-c-rate">–</b></div>
</div>
@if ($access)
    @php
        $shares = collect(array_keys(__('tools.cost.parts')))->mapWithKeys(fn ($k) => [$k => (float) $tool->setting('share_'.$k)])->all();
        $materials = collect(array_keys(__('tools.cost.units')))->mapWithKeys(fn ($k) => [$k => (float) $tool->setting($k)])->all();
    @endphp
    <div class="tpro" id="t-c-pro" data-shares='@json($shares)' data-materials='@json($materials)'>
        <h3>{{ __('tools.cost.breakdown') }}</h3>
        <table class="ttab" id="t-c-parts"><thead><tr><th>{{ __('tools.cost.item') }}</th><th>{{ __('tools.cost.share') }}</th><th>{{ __('tools.cost.amount') }}</th></tr></thead>
            <tbody>@foreach (__('tools.cost.parts') as $k => $label)<tr data-k="{{ $k }}"><td>{{ $label }}</td><td>{{ bn_digits((string) $shares[$k]) }}%</td><td>–</td></tr>@endforeach</tbody></table>
        <h3>{{ __('tools.cost.materials') }}</h3>
        <table class="ttab" id="t-c-mat"><thead><tr><th>{{ __('tools.cost.item') }}</th><th>{{ __('tools.cost.qty') }}</th></tr></thead>
            <tbody>@foreach (__('tools.cost.units') as $k => $label)<tr data-k="{{ $k }}"><td>{{ $label }}</td><td>–</td></tr>@endforeach</tbody></table>
    </div>
@else
    @include('tools.locked')
@endif
<p class="tnote"><x-ico n="info"/>{{ __('tools.cost.note') }}</p>
