{{-- Product image or the branded placeholder. Expects $src (url|null), $type (product type), optional $w (display width), $alt, $class, $eager. --}}
@if ($src)
    <img src="{{ $src }}" alt="{{ $alt ?? '' }}" width="{{ $w ?? 480 }}" height="{{ $w ?? 480 }}" @if (empty($eager)) loading="lazy" decoding="async" @else fetchpriority="high" @endif @if (! empty($class)) class="{{ $class }}" @endif>
@else
    <span class="noimg {{ $class ?? '' }}" role="img" aria-label="{{ $alt ?? '' }}"><x-ico n="{{ match ($type ?? null) { 'course' => 'video', 'software' => 'soft', 'bundle' => 'gift', default => 'dl' } }}" class="two"/></span>
@endif
