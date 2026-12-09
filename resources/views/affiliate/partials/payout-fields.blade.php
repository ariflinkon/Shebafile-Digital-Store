{{-- Payout method radio chips + account fields. $current: ['method','account','name'] or null; $methods from the controller. --}}
<div class="fld">
    <span class="l">{{ __('store.af.payout_method') }}</span>
    <div class="tchips">
        @foreach ($methods as $key => $label)
            <label><input type="radio" name="payout_method" value="{{ $key }}" @checked(old('payout_method', $current['method'] ?? null) === $key) @if ($required ?? false) required @endif><span>{{ $label }}</span></label>
        @endforeach
    </div>
</div>
<div class="g2">
    <div class="fld"><label class="l" for="payout_account">{{ __('store.af.account') }}</label><input class="f" id="payout_account" name="payout_account" value="{{ old('payout_account', $current['account'] ?? '') }}" maxlength="255" @if ($required ?? false) required @endif inputmode="text" autocomplete="off"></div>
    <div class="fld"><label class="l" for="payout_name">{{ __('store.af.account_name') }}</label><input class="f" id="payout_name" name="payout_name" value="{{ old('payout_name', $current['name'] ?? '') }}" maxlength="120" autocomplete="name"></div>
</div>
