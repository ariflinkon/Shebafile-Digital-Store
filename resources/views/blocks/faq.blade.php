{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-faq">
    <div class="wrap narrow">
        @if (! empty($block['heading']))<h2 class="c">{{ $block['heading'] }}</h2>@endif
        @foreach ($block['items'] as $item)
            <details class="q" @if ($loop->first) open @endif><summary>{{ $item['question'] }}<x-ico n="down"/></summary><div class="prose">{!! str($item['answer'] ?? '')->sanitizeHtml() !!}</div></details>
        @endforeach
    </div>
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => collect($block['items'])->map(fn ($i) => ['@type' => 'Question', 'name' => $i['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags($i['answer'] ?? '')]])->values()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
</section>
