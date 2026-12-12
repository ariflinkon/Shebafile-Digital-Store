{{-- Built-in tool: age-calculator (maths in public/store/tools.js). --}}
<div class="tgrid">
    <div class="fld"><label class="l" for="t-dob">{{ __('store.tools.age.dob') }}</label><input class="f" id="t-dob" type="date" max="{{ now()->toDateString() }}"></div>
    <div class="fld"><label class="l" for="t-on">{{ __('store.tools.age.on') }}</label><input class="f" id="t-on" type="date" value="{{ now()->toDateString() }}"></div>
</div>
<div class="tsum" id="t-age" data-result="{{ __('store.tools.age.result') }}" data-days="{{ __('store.tools.age.total_days') }}" data-next="{{ __('store.tools.age.next') }}">
    <div><b id="t-age-main">–</b><span id="t-age-sub"></span></div>
</div>
