<section class="band hcta">
    <div class="wrap">
        <div class="hctain">
            <x-ico n="head" class="two"/>
            <div>
                <h2>{{ __('content.help.still_need_help') }}</h2>
                <p>{{ __('store.ct.need_help_text') }}</p>
            </div>
            <a class="btn xl" href="{{ route('support.create') }}">{{ __('content.help.contact') }}<x-ico n="arrow"/></a>
        </div>
    </div>
</section>
