{{-- Built-in tool: taka-in-words (maths in public/store/tools.js). --}}
<div class="fld"><label class="l" for="t-amt">{{ __('store.tools.words.amount') }}</label><input class="f" id="t-amt" type="number" min="0" step="0.01" value="125050.50" inputmode="decimal"></div>
@foreach (['bn', 'en'] as $lang)
    <div class="tword"><span class="l">{{ __('store.tools.words.'.$lang) }}</span><p id="t-w-{{ $lang }}">–</p>
        <button type="button" class="btn sm out" data-copy="#t-w-{{ $lang }}" data-done="{{ __('store.tools.words.copied') }}"><x-ico n="copy"/>{{ __('store.tools.words.copy') }}</button></div>
@endforeach
