{{-- Meta tags every page gets. Pages can set @section('description'), @section('og_image') and @section('noindex'). --}}
@php
    $seoDescription = trim($__env->yieldContent('description')) ?: t(setting('seo.default_description'));
    $seoImage = trim($__env->yieldContent('og_image')) ?: \App\Models\Product::imageUrl(setting('seo.og_image'));
    $seoNoindex = setting('seo.noindex_site') || $__env->hasSection('noindex');
@endphp
<meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($seoDescription), 170, '') }}">
@if ($seoNoindex)<meta name="robots" content="noindex, nofollow">
@endif
<link rel="canonical" href="{{ url()->current() }}">
<meta property="og:site_name" content="{{ t(setting('general.site_name')) }}">
<meta property="og:type" content="@yield('og_type', 'website')">
<meta property="og:title" content="@yield('title', t(setting('general.site_name')))">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($seoDescription), 200, '') }}">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:locale" content="{{ app()->getLocale() === 'bn' ? 'bn_BD' : 'en_US' }}">
@if ($seoImage)<meta property="og:image" content="{{ $seoImage }}">
<meta name="twitter:card" content="summary_large_image">
@endif
@if (setting('seo.google_verification'))<meta name="google-site-verification" content="{{ setting('seo.google_verification') }}">
@endif
@if (setting('seo.bing_verification'))<meta name="msvalidate.01" content="{{ setting('seo.bing_verification') }}">
@endif
