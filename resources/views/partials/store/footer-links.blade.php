{{-- Footer list items from an admin menu. $items: [['label', 'url', 'new_tab', 'icon', 'badge', 'children']]. Children are flattened. --}}
@foreach ($items as $item)
    @if ($item['url'])
        <li><a href="{{ $item['url'] }}" @if ($item['new_tab']) target="_blank" rel="noopener" @endif><x-ico n="right"/>{{ $item['label'] }}@if ($item['badge'])<span class="mbdg">{{ $item['badge'] }}</span>@endif</a></li>
    @endif
    @if (! empty($item['children']))
        @include('partials.store.footer-links', ['items' => $item['children']])
    @endif
@endforeach
