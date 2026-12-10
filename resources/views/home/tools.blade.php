@use('App\Support\Storefront')
{{-- 6. Free tools --}}
<section class="band lav">
    <div class="wrap c">
        <h2>{{ $d['heading'] ?? null ?: __('store.tools.title') }}</h2>
        <p class="lead">{{ $d['text'] ?? null ?: __('store.tools.lead') }}</p>
        <a class="btn" href="{{ route('tools.index') }}" style="margin-top:22px">{{ __('store.tools.all') }}<x-ico n="arrow"/></a>
        @include('tools.cards')
    </div>
</section>
