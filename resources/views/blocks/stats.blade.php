{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-stats">
    <div class="wrap">
        <div class="stats">
            @foreach ($block['items'] as $item)
                <div><div class="top"><b>{{ bn_digits($item['value'] ?? '') }}</b></div><span>{{ $item['label'] ?? '' }}</span></div>
            @endforeach
        </div>
    </div>
</section>
