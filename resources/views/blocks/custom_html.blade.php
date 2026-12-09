{{-- Page-builder block: raw HTML/CSS/JS written by staff in the admin. Printed as is on purpose. --}}
@if (! empty($block['css']))<style>{!! $block['css'] !!}</style>@endif
@if (! empty($block['html']))
<section id="{{ $id }}" class="blk blk-html"><div class="wrap">{!! $block['html'] !!}</div></section>
@endif
@if (! empty($block['js']))<script>{!! $block['js'] !!}</script>@endif
