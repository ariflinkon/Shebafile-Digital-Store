{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-video">
    <figure class="wrap narrow">
        <div class="vid">
            <button type="button" data-embed="{{ $block['embed_url'] }}{{ str_contains($block['embed_url'], '?') ? '&' : '?' }}autoplay=1" aria-label="{{ __('store.product.play_video') }}"
                @if (preg_match('~youtube-nocookie\.com/embed/([\w-]{11})~', $block['embed_url'], $m)) style="background-image:url('https://i.ytimg.com/vi/{{ $m[1] }}/hqdefault.jpg')" @endif>
                <span><x-ico n="play"/></span>
            </button>
        </div>
        @if (! empty($block['caption']))<figcaption>{{ $block['caption'] }}</figcaption>@endif
    </figure>
</section>
