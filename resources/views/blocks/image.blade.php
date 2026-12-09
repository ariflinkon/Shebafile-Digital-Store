{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-img">
    <figure class="wrap narrow">
        @if (! empty($block['link']))<a href="{{ $block['link'] }}">@endif
        <img src="{{ $block['image_url'] }}" alt="{{ $block['caption'] ?? '' }}" loading="lazy" decoding="async">
        @if (! empty($block['link']))</a>@endif
        @if (! empty($block['caption']))<figcaption>{{ $block['caption'] }}</figcaption>@endif
    </figure>
</section>
