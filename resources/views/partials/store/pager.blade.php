{{-- Pagination for storefront listings: $products->links('partials.store.pager'). --}}
@if ($paginator->hasPages())
    <nav class="pager" aria-label="{{ __('store.shop.showing', ['from' => bn_digits($paginator->firstItem()), 'to' => bn_digits($paginator->lastItem()), 'total' => bn_digits($paginator->total())]) }}">
        @if ($paginator->onFirstPage())
            <span class="off" aria-hidden="true"><x-ico n="left"/></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('store.shop.prev') }}"><x-ico n="left"/></a>
        @endif
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="off">…</span>
            @else
                @foreach ($element as $page => $link)
                    @if ($page == $paginator->currentPage())
                        <span class="on" aria-current="page">{{ bn_digits($page) }}</span>
                    @else
                        <a href="{{ $link }}">{{ bn_digits($page) }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('store.shop.next') }}"><x-ico n="right"/></a>
        @else
            <span class="off" aria-hidden="true"><x-ico n="right"/></span>
        @endif
    </nav>
@endif
