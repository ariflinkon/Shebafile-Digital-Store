{{--
    Storefront layout (design v2, WebsitePlanet style). Plain CSS + a small vanilla JS file from
    public/store; fonts are self-hosted. Pages fill @section('content') and may set
    title, description, og_image, noindex, and @push('head') / @push('scripts').
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') · {{ t(setting('general.site_name')) }}@else{{ t(setting('general.site_name')) }} · {{ t(setting('general.tagline')) }}@endif</title>
    <script>try{var t=localStorage.getItem('sf-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
    @php($fonts = \App\Support\Fonts::head())
    @if ($fonts['preload_en'])<link rel="preload" href="/store/fonts/plus-jakarta-sans-latin.woff2" as="font" type="font/woff2" crossorigin>@endif
    @if (is_bn() && $fonts['preload_bn'])<link rel="preload" href="/store/fonts/anek-bangla-bengali.woff2" as="font" type="font/woff2" crossorigin>@endif
    <link rel="stylesheet" href="{{ \App\Support\Storefront::asset('store.css') }}">
    @foreach ($fonts['links'] as $href)<link rel="stylesheet" href="{{ $href }}">@endforeach
    <style>{!! $fonts['css'] !!}</style>
    <meta name="theme-color" content="#FFFFFF" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0D0A2B" media="(prefers-color-scheme: dark)">
    @include('partials.seo')
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    @foreach (config('shebafile.locales') as $code => $meta)
        <link rel="alternate" hreflang="{{ $meta['hreflang'] }}" href="{{ localized_url($code) }}">
    @endforeach
    @include('partials.tracking.head')
    @stack('head')
    <script src="{{ \App\Support\Storefront::asset('store.js') }}" defer></script>
</head>
<body class="@yield('body_class')">
@include('partials.tracking.body')
<a class="skip" href="#main">{{ __('store.skip') }}</a>
@include('partials.store.header', ['bare' => $__env->hasSection('bare_header')])
<main id="main">
    @if (session('status'))
        <div class="flash" role="status"><x-ico n="tick"/><span>{{ session('status') }}</span><button type="button" class="ib" data-close aria-label="{{ __('store.close') }}"><x-ico n="x"/></button></div>
    @endif
    @yield('content')
</main>
@include('partials.store.footer')
@include('partials.store.engage')
@stack('scripts')
@include('partials.tracking.events')
</body>
</html>
