@props(['n'])
<svg {{ $attributes->merge(['class' => 'ic']) }} aria-hidden="true" focusable="false"><use href="{{ \App\Support\Storefront::asset('icons.svg') }}#i-{{ $n }}"/></svg>
