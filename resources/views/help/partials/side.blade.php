<aside class="hside">
    <div class="pnl">
        <h3>{{ __('store.ct.categories') }}</h3>
        <nav>
            @foreach ($categories as $cat)
                <a href="{{ $cat->url() }}" @class(['on' => $cat->is($current)])><x-ico n="{{ \App\Support\Storefront::heroIcon($cat->icon) }}" class="two"/>{{ t($cat->name) }}</a>
            @endforeach
        </nav>
    </div>
    <a class="hside-cta" href="{{ route('support.create') }}"><x-ico n="chat" class="two"/><span><b>{{ __('content.help.still_need_help') }}</b>{{ __('content.help.contact') }}</span><x-ico n="arrow"/></a>
</aside>
