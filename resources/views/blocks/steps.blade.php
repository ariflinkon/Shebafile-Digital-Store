{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-steps">
    <div class="wrap">
        @if (! empty($block['heading']))<h2 class="c">{{ $block['heading'] }}</h2>@endif
        <ol class="sgrid">
            @foreach ($block['items'] as $item)
                <li><span class="n">{{ bn_digits($loop->iteration) }}</span><b>{{ $item['title'] ?? '' }}</b>@if (! empty($item['text']))<p>{{ $item['text'] }}</p>@endif</li>
            @endforeach
        </ol>
    </div>
</section>
