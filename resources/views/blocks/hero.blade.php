{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
@php($style = in_array($block['style'] ?? 'brand', ['light', 'brand', 'dark'], true) ? ($block['style'] ?? 'brand') : 'brand')
<section id="{{ $id }}" class="blk blk-hero s-{{ $style }} @if ($style !== 'light') dots @endif">
    <div class="wrap bh-in @if (! empty($block['image_url'])) has-img @endif">
        <div>
            @if (! empty($block['eyebrow']))<span class="eyebrow">{{ $block['eyebrow'] }}</span>@endif
            @if (! empty($block['heading']))<h1>{{ $block['heading'] }}</h1>@endif
            @if (! empty($block['text']))<p class="sub">{{ $block['text'] }}</p>@endif
            @if (! empty($block['button_label']) || ! empty($block['secondary_label']))
                <div class="row mt-s">
                    @if (! empty($block['button_label']) && ! empty($block['button_url']))<a class="btn xl" href="{{ $block['button_url'] }}">{{ $block['button_label'] }}<x-ico n="arrow"/></a>@endif
                    @if (! empty($block['secondary_label']) && ! empty($block['secondary_url']))<a class="btn out xl" href="{{ $block['secondary_url'] }}">{{ $block['secondary_label'] }}</a>@endif
                </div>
            @endif
        </div>
        @if (! empty($block['image_url']))<img src="{{ $block['image_url'] }}" alt="" width="720" height="540" decoding="async">@endif
    </div>
</section>
