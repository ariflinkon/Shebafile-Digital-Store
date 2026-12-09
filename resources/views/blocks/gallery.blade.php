{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-gal">
    <figure class="wrap">
        <div class="pgal">
            @foreach ($block['image_urls'] as $url)
                <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="" loading="lazy" decoding="async"></a>
            @endforeach
        </div>
        @if (! empty($block['caption']))<figcaption>{{ $block['caption'] }}</figcaption>@endif
    </figure>
</section>
