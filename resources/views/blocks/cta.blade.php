{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
@php($style = $block['style'] ?? 'brand')
<section id="{{ $id }}" class="blk blk-cta">
    <div class="wrap">
        <div class="ctab s-{{ in_array($style, ['light', 'brand', 'dark'], true) ? $style : 'brand' }}">
            <div>
                @if (! empty($block['heading']))<h2>{{ $block['heading'] }}</h2>@endif
                @if (! empty($block['text']))<p>{{ $block['text'] }}</p>@endif
            </div>
            @if (! empty($block['button_label']) && ! empty($block['button_url']))<a class="btn xl" href="{{ $block['button_url'] }}">{{ $block['button_label'] }}<x-ico n="arrow"/></a>@endif
        </div>
    </div>
</section>
