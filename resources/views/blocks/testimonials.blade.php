{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-tst">
    <div class="wrap">
        @if (! empty($block['heading']))<h2 class="c">{{ $block['heading'] }}</h2>@endif
        <div class="tgrid">
            @foreach ($block['items'] as $item)
                <figure class="tst">
                    @if (! empty($item['rating']))@include('partials.store.stars', ['rating' => (int) $item['rating']])@endif
                    <blockquote>{{ $item['text'] ?? '' }}</blockquote>
                    <figcaption>
                        @if (! empty($item['photo_url']))<img src="{{ $item['photo_url'] }}" alt="" width="44" height="44" loading="lazy">@else<span class="av">{{ mb_substr($item['name'] ?? '?', 0, 1) }}</span>@endif
                        <span><b>{{ $item['name'] ?? '' }}</b>@if (! empty($item['role']))<small>{{ $item['role'] }}</small>@endif</span>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>
