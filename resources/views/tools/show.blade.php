{{-- One tool (ToolController::show): $tool, $gate (sign-in needed), $access (null = details locked), $tax, $unlockLabel.
     Built-in tools: tools/builtin/{slug}.blade.php + public/store/tools.js. Bundle tools: HTML/CSS/JS saved in Admin → Tools. --}}
@extends('layouts.app')
@section('title', $tool->title())
@section('description', t($tool->summary))

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb"><a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/><a href="{{ route('tools.index') }}">{{ __('store.tools.menu') }}</a><x-ico n="right"/><span>{{ $tool->title() }}</span></nav>
        <h1>{{ $tool->title() }}@if ($tool->isPaid()) <span class="tbadge">{{ __('tools.pro') }}</span>@endif</h1>
        <p class="sub">{{ t($tool->summary) }}</p>
    </div>
</section>

<section class="band">
    <div class="wrap">
        @if ($gate)
            <div class="tool tgate">
                <span class="tlock-ic"><x-ico n="user"/></span>
                <h2>{{ __('tools.gate_title') }}</h2>
                <p>{{ __('tools.gate_text') }}</p>
                <div class="tgate-b">
                    <a class="btn" href="{{ route('login') }}">{{ __('tools.login') }}</a>
                    <a class="btn out" href="{{ route('register') }}">{{ __('tools.register') }}</a>
                </div>
            </div>
        @else
            <div class="tool" data-tool="{{ $tool->slug }}" data-locale="{{ app()->getLocale() }}" data-unlocked="{{ $access ? 1 : 0 }}">
                @if ($tool->isPaid() && $access)
                    <div class="taccess">
                        <span><x-ico n="unlock"/>{{ $access['until'] ? __('tools.access_until', ['date' => bn_digits($access['until']->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('j F Y, g:i A'))]) : __('tools.access_forever') }}</span>
                        <button type="button" class="btn sm out" data-print><x-ico n="printer"/>{{ __('tools.print') }}</button>
                    </div>
                @endif

                @if ($tool->source === 'builtin')
                    @include('tools.builtin.'.$tool->slug)
                @else
                    @if (filled($tool->code['style'] ?? null))<style>{!! $tool->code['style'] !!}</style>@endif
                    <div class="tbundle">{!! $tool->code['markup'] ?? '' !!}</div>
                    @if ($tool->isPaid())
                        @if ($access)
                            <div class="tpro">{!! $tool->code['premium'] ?? '' !!}</div>
                        @else
                            @include('tools.locked')
                        @endif
                    @endif
                @endif
                <p class="tnote"><x-ico n="warn"/>{{ __('store.tools.note') }}</p>
            </div>
        @endif

        @if (filled(t($tool->description)))
            <div class="tdesc prose">{!! nl2br(e(t($tool->description))) !!}</div>
        @endif

        <h2 class="sec-h">{{ __('store.tools.others') }}</h2>
        @include('tools.cards', ['except' => $tool->slug])
    </div>
</section>
@endsection

@push('scripts')
    @php($toolJs = ['slug' => $tool->slug, 'locale' => app()->getLocale(), 'unlocked' => (bool) $access, 'signedIn' => auth('web')->check()])
    <script>window.ShebaTool = {{ Js::from($toolJs) }};</script>
    <script src="{{ \App\Support\Storefront::asset('tools.js') }}" defer></script>
    @if (! $gate && $tool->source === 'bundle' && filled($tool->code['script'] ?? null))
        <script>{!! $tool->code['script'] !!}</script>
    @endif
@endpush
