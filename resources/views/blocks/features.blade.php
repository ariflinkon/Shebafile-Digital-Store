{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
@php($cols = max(2, min(4, (int) ($block['columns'] ?? 3))))
<section id="{{ $id }}" class="blk blk-feat">
    <div class="wrap">
        @if (! empty($block['heading']))<h2 class="c">{{ $block['heading'] }}</h2>@endif
        <div class="fgrid" style="--cols:{{ $cols }}">
            @foreach ($block['items'] as $item)
                <div>
                    <x-ico n="{{ \App\Support\Storefront::heroIcon($item['icon'] ?? null) }}" class="two"/>
                    @if (! empty($item['title']))<h3>{{ $item['title'] }}</h3>@endif
                    @if (! empty($item['text']))<p>{{ $item['text'] }}</p>@endif
                </div>
            @endforeach
        </div>
    </div>
</section>
