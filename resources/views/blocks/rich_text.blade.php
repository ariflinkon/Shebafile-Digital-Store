{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-text">
    <div class="wrap narrow prose">{!! str($block['content'] ?? '')->sanitizeHtml() !!}</div>
</section>
