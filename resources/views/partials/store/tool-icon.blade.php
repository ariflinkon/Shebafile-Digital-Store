{{-- A tool's icon: the uploaded custom icon when set, else the built-in sprite icon. Expects $card (ToolService::cards() row)
     or $tool (Tool model); optional $class. --}}
@php
    $iconUrl = isset($tool) ? $tool->customIconUrl() : ($card['custom_icon'] ?? null);
    $iconName = isset($tool) ? $tool->icon : ($card['icon'] ?? 'calc');
@endphp
@if ($iconUrl)
    <img class="tico {{ $class ?? '' }}" src="{{ $iconUrl }}" alt="" width="40" height="40" loading="lazy" decoding="async">
@else
    <x-ico n="{{ $iconName ?: 'calc' }}" class="two {{ $class ?? '' }}"/>
@endif
