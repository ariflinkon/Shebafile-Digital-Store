{{-- One tool (ToolController::show): $tool, $gate (sign-in needed), $access (null = details locked), $tax, $unlockLabel,
     $exportUnlocked / $exportLabel (pay-per-export: PDF / Excel / Word downloads need a payment when the tool has an export fee).
     Built-in tools: tools/builtin/{slug}.blade.php + public/store/tools.js. Bundle tools: HTML/CSS/JS saved in Admin → Tools. --}}
@extends('layouts.app')
@section('title', $tool->title())
@section('description', t($tool->summary))

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb"><a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/><a href="{{ route('tools.index') }}">{{ __('store.tools.menu') }}</a><x-ico n="right"/><span>{{ $tool->title() }}</span></nav>
        <h1>@if ($tool->customIconUrl())<img class="tico-h" src="{{ $tool->customIconUrl() }}" alt="" width="40" height="40">@endif{{ $tool->title() }}@if ($tool->isPaid()) <span class="tbadge">{{ __('tools.pro') }}</span>@endif</h1>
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
                @if (($tool->isPaid() && $access) || $tool->hasExportFee())
                    <div class="taccess">
                        @if ($tool->isPaid() && $access)
                            <span><x-ico n="unlock"/>{{ $access['until'] ? __('tools.access_until', ['date' => bn_digits($access['until']->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('j F Y, g:i A'))]) : __('tools.access_forever') }}</span>
                        @else
                            <span><x-ico n="{{ $exportUnlocked ? 'unlock' : 'lock' }}"/>{{ $exportUnlocked ? __('tools.export.open') : __('tools.export.locked', ['price' => money($tool->export_price)]) }}</span>
                        @endif
                        <span class="texp">
                            @foreach ($tool->hasExportFee() ? $tool->exportFormats() : ['pdf'] as $format)
                                <button type="button" class="btn sm out" data-export="{{ $format }}"><x-ico n="{{ ['pdf' => 'printer', 'excel' => 'sheet', 'word' => 'word'][$format] }}"/>{{ $format === 'pdf' && ! $tool->hasExportFee() ? __('tools.print') : __('tools.export.as', ['format' => \App\Models\Tool::EXPORT_FORMATS[$format]]) }}</button>
                            @endforeach
                        </span>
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

        @if ($tool->hasExportFee() && ! $exportUnlocked && ! $gate)
            <dialog class="texpm" id="tool-export-pay" aria-labelledby="texpm-h">
                <form method="dialog" class="texpm-x"><button class="ib" aria-label="{{ __('store.close') }}"><x-ico n="x"/></button></form>
                <span class="tlock-ic"><x-ico n="dl"/></span>
                <h3 id="texpm-h">{{ __('tools.export.title') }}</h3>
                <p class="muted">{{ __('tools.export.text', ['formats' => implode(' / ', array_map(fn ($f) => \App\Models\Tool::EXPORT_FORMATS[$f], $tool->exportFormats())), 'time' => $exportLabel]) }}</p>
                <div class="texpm-p"><b>{{ money($tool->export_price) }}</b><small>{{ __('tools.export.once') }}</small></div>
                @auth('web')
                    <form method="post" action="{{ route('tools.buy', $tool) }}">
                        @csrf
                        <input type="hidden" name="option" value="export">
                        <button class="btn wide" type="submit"><x-ico n="lock"/>{{ __('tools.export.pay', ['price' => money($tool->export_price)]) }}</button>
                    </form>
                    <p class="tnote"><x-ico n="shield"/>{{ __('tools.pay_note') }}</p>
                @else
                    <a class="btn wide" href="{{ route('login') }}"><x-ico n="user"/>{{ __('tools.login_to_buy') }}</a>
                @endauth
            </dialog>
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
    @php($toolJs = ['slug' => $tool->slug, 'title' => $tool->title(), 'locale' => app()->getLocale(), 'unlocked' => (bool) $access, 'signedIn' => auth('web')->check(),
        'exportFeeEnabled' => $tool->hasExportFee(), 'exportPrice' => $tool->hasExportFee() ? (float) $tool->export_price : null,
        'exportFormats' => $tool->exportFormats(), 'exportUnlocked' => $exportUnlocked])
    <script>window.ShebaTool = {{ Js::from($toolJs) }};</script>
    <script src="{{ \App\Support\Storefront::asset('tools.js') }}" defer></script>
    @if (! $gate && $tool->source === 'bundle' && filled($tool->code['script'] ?? null))
        <script>{!! $tool->code['script'] !!}</script>
    @endif
@endpush
