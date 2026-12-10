{{-- Checkout fields set in Admin → Settings → Checkout (checkout_fields()): phone, district, note and custom questions.
     $prefix makes ids unique; $compact (product-page checkout) shows the phone plus required fields only. --}}
@php($prefix ??= 'co')
@php($compact ??= false)
@php($only ??= null)
@php($except ??= [])
@foreach (checkout_fields() as $field)
    @continue($only !== null && ! in_array($field['name'], $only, true))
    @continue(in_array($field['name'], $except, true))
    @continue($compact && ! $field['required'] && ! in_array($field['name'], ['phone', 'note'], true))
    @php($key = str_replace(['[', ']'], ['.', ''], $field['name']))
    @php($id = $prefix.'-'.\Illuminate\Support\Str::slug($key))
    @php($value = old($key, $field['name'] === 'phone' ? auth('web')->user()?->phone : null))
    @if ($field['type'] === 'checkbox')
        <label class="ck sm fld"><input type="checkbox" name="{{ $field['name'] }}" value="1" @checked($value) @if ($field['required']) required @endif>{{ $field['label'] }} @if ($field['required'])<i class="req">*</i>@endif</label>
    @else
        <div class="fld">
            <label class="l" for="{{ $id }}">{{ $field['label'] }} @if ($field['required'])<i>*</i>@else<small class="opt">{{ __('store.flow.optional') }}</small>@endif</label>
            @if ($field['type'] === 'textarea')
                <textarea class="f" id="{{ $id }}" name="{{ $field['name'] }}" rows="3" maxlength="1000" @if ($field['required']) required @endif>{{ $value }}</textarea>
            @elseif ($field['type'] === 'select')
                <select class="f" id="{{ $id }}" name="{{ $field['name'] }}" @if ($field['required']) required @endif>
                    <option value="">{{ __('store.flow.choose') }}</option>
                    @foreach ($field['options'] as $option)<option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>@endforeach
                </select>
            @elseif ($field['type'] === 'tel')
                <input class="f" type="tel" id="{{ $id }}" name="{{ $field['name'] }}" value="{{ $value }}" maxlength="20" autocomplete="tel" inputmode="tel" placeholder="01XXXXXXXXX" @if ($field['required']) required @endif>
            @else
                <input class="f" type="text" id="{{ $id }}" name="{{ $field['name'] }}" value="{{ $value }}" maxlength="{{ $field['name'] === 'district' ? 60 : 1000 }}" @if ($field['name'] === 'district') autocomplete="address-level2" @endif @if ($field['required']) required @endif>
            @endif
        </div>
    @endif
@endforeach
