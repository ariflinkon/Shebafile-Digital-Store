{{-- Built-in paid tool: loan EMI. EMI and totals are free; the month-by-month schedule needs an unlock. --}}
<div class="tgrid">
    <div class="fld"><label class="l" for="t-loan">{{ __('tools.emi.amount') }}</label><input class="f" id="t-loan" type="number" min="1000" step="1000" value="{{ (float) $tool->setting('amount') }}" inputmode="numeric"></div>
    <div class="fld"><label class="l" for="t-rate">{{ __('tools.emi.rate') }}</label><input class="f" id="t-rate" type="number" min="0" max="60" step="0.05" value="{{ (float) $tool->setting('rate') }}" inputmode="decimal"></div>
    <div class="fld"><label class="l" for="t-years">{{ __('tools.emi.years') }}</label><input class="f" id="t-years" type="number" min="1" max="30" step="1" value="{{ (int) $tool->setting('years') }}" inputmode="numeric"></div>
</div>
<div class="tsum">
    <div><span>{{ __('tools.emi.emi') }}</span><b id="t-e-emi">–</b></div>
    <div><span>{{ __('tools.emi.interest') }}</span><b id="t-e-int">–</b></div>
    <div><span>{{ __('tools.emi.payable') }}</span><b id="t-e-total">–</b></div>
</div>
@if ($access)
    <div class="tpro" id="t-e-pro">
        <h3>{{ __('tools.emi.yearly') }}</h3>
        <table class="ttab" id="t-e-years"><thead><tr><th>{{ __('tools.emi.year') }}</th><th>{{ __('tools.emi.principal') }}</th><th>{{ __('tools.emi.int') }}</th><th>{{ __('tools.emi.balance') }}</th></tr></thead><tbody></tbody></table>
        <h3>{{ __('tools.emi.schedule') }}</h3>
        <div class="tscroll"><table class="ttab" id="t-e-sched"><thead><tr><th>{{ __('tools.emi.month') }}</th><th>{{ __('tools.emi.principal') }}</th><th>{{ __('tools.emi.int') }}</th><th>{{ __('tools.emi.balance') }}</th></tr></thead><tbody></tbody></table></div>
    </div>
@else
    @include('tools.locked')
@endif
<p class="tnote"><x-ico n="info"/>{{ __('tools.emi.note') }}</p>
