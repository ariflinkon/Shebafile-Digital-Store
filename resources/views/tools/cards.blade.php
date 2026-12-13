{{-- Tool cards from Admin → Tools ($except = slug to leave out). Used on the home page, /tools and under each tool. --}}
@php($toolCards = $tools ?? \App\Services\Tools\ToolService::cards())
<div class="tools">
    @foreach ($toolCards as $card)
        @continue(($except ?? null) === $card['slug'])
        <div>
            @include('partials.store.tool-icon', ['card' => $card])
            <h3>{{ t($card['name']) }}@if ($card['type'] === 'paid') <span class="tbadge">{{ __('tools.pro') }}</span>@elseif ($card['export_fee_enabled'] ?? false) <span class="tbadge">{{ __('tools.badge.export') }}</span>@endif</h3>
            <p>{{ t($card['summary']) }}</p>
            <a class="lk" href="{{ route('tools.show', $card['slug']) }}">{{ __('tools.open') }}<x-ico n="arrow"/></a>
        </div>
    @endforeach
</div>
