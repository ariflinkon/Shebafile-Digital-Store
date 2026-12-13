{{-- Product image or the branded placeholder. Expects $src (url|null), $type (product type), optional $w (display width), $alt, $class, $eager,
     $ratio ("10:7" | "4:3": product image shape; sets the height attribute and the ratio-* class; square when not given). --}}
@php
    $w ??= 480;
    $ratio ??= null;
    [$rw, $rh] = match ($ratio) { '4:3' => [4, 3], '10:7' => [10, 7], default => [1, 1] };
    $h = (int) round($w * $rh / $rw);
    $ratioClass = $ratio ? 'ratio-'.str_replace(':', '-', $ratio) : null;
    $classes = trim(($class ?? '').' '.$ratioClass);
@endphp
@if ($src)
    <img src="{{ $src }}" alt="{{ $alt ?? '' }}" width="{{ $w }}" height="{{ $h }}" @if (empty($eager)) loading="lazy" decoding="async" @else fetchpriority="high" @endif @if ($classes !== '') class="{{ $classes }}" @endif>
@else
    <span class="noimg {{ $classes }}" role="img" aria-label="{{ $alt ?? '' }}"><x-ico n="{{ match ($type ?? null) { 'course' => 'video', 'software' => 'soft', 'bundle' => 'gift', default => 'dl' } }}" class="two"/></span>
@endif
