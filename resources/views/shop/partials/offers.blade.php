{{-- Linked products inside the product-page order form: order bumps and "bought together".
     Ticked ones are posted as bumps[] and charged with the order. Looks and titles: Products → Checkout settings;
     each link can carry its own offer line (product's Linked products tab). Expects $bumps, $together. --}}
@php
    $groups = array_filter([
        ['items' => $bumps, 'style' => setting('checkout.bump_style') ?: 'highlight', 'title' => t(setting('checkout.bump_heading')) ?: __('store.product.bump_heading')],
        ['items' => $together, 'style' => setting('checkout.fbt_style') ?: 'cards', 'title' => t(setting('checkout.fbt_heading')) ?: __('store.product.together')],
    ], fn ($g) => $g['items']->isNotEmpty());
@endphp
@foreach ($groups as $group)
    <fieldset class="offers of-{{ $group['style'] }}">
        <legend>{{ $group['title'] }}</legend>
        <div class="ofl">
            @foreach ($group['items'] as $item)
                @php($normal = $item->price())
                @php($op = (float) ($item->pivot->special_price ?? $normal))
                @php($line = t(json_decode((string) $item->pivot->offer_text, true)))
                <label class="ofi">
                    <input type="checkbox" name="bumps[]" value="{{ $item->id }}" data-bump-price="{{ $op }}" @checked(in_array($item->id, old('bumps', [])))>
                    @if ($group['style'] !== 'compact')
                        @include('partials.store.thumb', ['src' => \App\Support\Storefront::image($item, $group['style'] === 'cards' ? 240 : 160), 'type' => $item->type, 'w' => $group['style'] === 'cards' ? 240 : 64])
                    @endif
                    <span class="oft">
                        <b>{{ t($item->name) }}</b>
                        <span class="ofp">@if ($op < $normal)<s>{{ money($normal) }}</s> @endif{{ $op > 0 ? money($op) : __('store.free') }}</span>
                        @if ($line)<small>{{ $line }}</small>@endif
                    </span>
                </label>
            @endforeach
        </div>
    </fieldset>
@endforeach
