{{--
    Placeholder storefront layout. The real design comes with the frontend phase
    (after the design references). Kept dependency-free: no JS, one small inline CSS.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.tracking.head')
    @stack('head')
    <title>@yield('title', t(setting('general.site_name')))</title>
    @include('partials.seo')
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    @foreach (config('shebafile.locales') as $code => $meta)
        <link rel="alternate" hreflang="{{ $meta['hreflang'] }}" href="{{ localized_url($code) }}">
    @endforeach
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ config('shebafile.fonts.google_fonts_url') }}">
    <style>
        :root {
            --sf-indigo: {{ config('shebafile.brand.midnight_indigo') }};
            --sf-purple: {{ config('shebafile.brand.royal_purple') }};
            --sf-violet: {{ config('shebafile.brand.deep_violet') }};
            --sf-lavender: {{ config('shebafile.brand.lavender') }};
            --sf-white: #fff;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "{{ config('shebafile.fonts.bn') }}", system-ui, sans-serif; color: var(--sf-indigo); background: var(--sf-lavender); line-height: 1.6; }
        a { color: var(--sf-purple); }
        header, main, footer { max-width: 960px; margin: 0 auto; padding: 16px; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        header img { height: 36px; width: auto; display: block; }
        nav { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; font-size: 15px; }
        .card { background: var(--sf-white); border-radius: 16px; padding: 24px; max-width: 460px; margin: 24px auto; box-shadow: 0 8px 30px rgb(27 19 86 / .08); }
        .card.wide { max-width: 760px; }
        label { display: block; font-weight: 500; margin: 12px 0 4px; }
        input[type=text], input[type=email], input[type=password], input[type=tel], select { width: 100%; padding: 10px 12px; border: 1px solid #d8cde6; border-radius: 10px; font: inherit; }
        .check { display: flex; gap: 8px; align-items: center; font-weight: 400; }
        .btn { display: inline-flex; justify-content: center; align-items: center; gap: 8px; width: 100%; margin-top: 16px; padding: 11px 16px; border: 0; border-radius: 10px; background: var(--sf-purple); color: #fff; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.outline { background: #fff; color: var(--sf-indigo); border: 1px solid #d8cde6; }
        .btn.link { width: auto; margin: 0; padding: 0; background: none; color: var(--sf-purple); font-weight: 500; }
        .alert { padding: 10px 12px; border-radius: 10px; margin-bottom: 12px; background: #fdecec; color: #8a1c1c; }
        .alert.ok { background: #e9f8ef; color: #17633a; }
        .muted { color: #6b6290; font-size: 14px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 12px; }
        .tile { background: var(--sf-lavender); border-radius: 12px; padding: 16px; text-decoration: none; color: inherit; }
    </style>
</head>
<body>
@include('partials.tracking.body')
<header>
    <a href="{{ route('home') }}" aria-label="{{ t(setting('general.site_name')) }}">
        <img src="/brand/shebafile-logo.webp" alt="ShebaFile" width="130" height="36">
    </a>
    <nav>
        @foreach (config('shebafile.locales') as $code => $meta)
            @unless ($code === app()->getLocale())
                <a href="{{ route('preferences.locale', $code) }}" hreflang="{{ $meta['hreflang'] }}">{{ $meta['native'] }}</a>
            @endunless
        @endforeach
        @if (feature('multi_currency'))
            @foreach (app(\App\Support\CurrencyManager::class)->activeCodes() as $code)
                @unless ($code === current_currency())
                    <a href="{{ route('preferences.currency', $code) }}">{{ $code }}</a>
                @endunless
            @endforeach
        @endif
        @auth('web')
            <a href="{{ route('account.dashboard') }}">{{ __('account.dashboard.title') }}</a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="btn link" type="submit">{{ __('account.logout') }}</button></form>
        @else
            <a href="{{ route('login') }}">{{ __('account.login.title') }}</a>
        @endauth
    </nav>
</header>
<main>
    @if (session('status'))
        <div class="alert ok" role="status">{{ session('status') }}</div>
    @endif
    @yield('content')
</main>
<footer class="muted">&copy; {{ bn_digits(date('Y')) }} {{ t(setting('general.site_name')) }}</footer>
@include('partials.tracking.events')
</body>
</html>
