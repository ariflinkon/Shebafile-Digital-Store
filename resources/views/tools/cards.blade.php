{{-- Tool cards ($except = slug to leave out). Used on the home page, /free-tools and under each tool. --}}
<div class="tools">
    @foreach (__('store.tools.list') as $slug => $tool)
        @continue(($except ?? null) === $slug)
        <div>
            <x-ico n="{{ $tool['icon'] }}" class="two"/>
            <h3>{{ $tool['name'] }}</h3>
            <p>{{ $tool['text'] }}</p>
            <a class="lk" href="{{ route('tools.show', $slug) }}">{{ $tool['cta'] }}<x-ico n="arrow"/></a>
        </div>
    @endforeach
</div>
