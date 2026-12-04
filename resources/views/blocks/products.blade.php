{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
@php($block['products']->loadMissing('categories'))
<section id="{{ $id }}" class="blk blk-prod">
    <div class="wrap">
        @if (! empty($block['heading']))<h2 class="c">{{ $block['heading'] }}</h2>@endif
        <div class="grid g3">@foreach ($block['products'] as $product)<x-product-card :product="$product"/>@endforeach</div>
    </div>
</section>
