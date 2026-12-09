{{-- Blog article (BlogController::show): $post (category, author), $products, $related. --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@php
    $seo = $post->seo ?? [];
    $title = t($post->title);
    $cover = $post->coverUrl();
    $desc = t($seo['description'] ?? null) ?: Storefront::excerpt(t($post->excerpt) ?: t($post->body), 160);
    $share = urlencode($post->url());
@endphp
@section('title', t($seo['title'] ?? null) ?: $title)
@section('description', $desc)
@section('og_type', 'article')
@if ($cover)@section('og_image', $cover)@endif
@if (! empty($seo['noindex']))@section('noindex', '1')@endif

@push('head')
<script type="application/ld+json">{!! json_encode(array_filter([
    '@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $title, 'description' => $desc,
    'image' => $cover, 'datePublished' => $post->published_at?->toIso8601String(), 'dateModified' => $post->updated_at?->toIso8601String(),
    'author' => $post->author ? ['@type' => 'Person', 'name' => $post->author->name] : null,
    'mainEntityOfPage' => $post->url(),
]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb">
            <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
            <a href="{{ route('blog.index') }}">{{ __('content.blog.title') }}</a>
            @if ($post->category)<x-ico n="right"/><a href="{{ $post->category->url() }}">{{ t($post->category->name) }}</a>@endif
        </nav>
        <h1 class="ah1">{{ $title }}</h1>
        <div class="ameta">
            @if ($post->author)<span class="aby"><i>{{ mb_substr($post->author->name, 0, 1) }}</i>{{ __('store.ct.by', ['name' => $post->author->name]) }}</span>@endif
            @if ($post->published_at)<span><x-ico n="calc"/><time datetime="{{ $post->published_at->toDateString() }}">{{ bn_digits($post->published_at->translatedFormat('j F Y')) }}</time></span>@endif
            @if ($post->reading_minutes)<span><x-ico n="clock"/>{{ __('content.blog.minutes', ['count' => bn_digits($post->reading_minutes)]) }}</span>@endif
        </div>
    </div>
</section>

<section class="band artband">
    <div class="wrap artg">
        <article class="art">
            @if ($cover)<img class="acover" src="{{ $cover }}" alt="" width="1200" height="675" decoding="async" fetchpriority="high">@endif
            @if (filled(t($post->excerpt)))<p class="alead">{{ t($post->excerpt) }}</p>@endif
            <div class="prose">{!! str(t($post->body))->sanitizeHtml() !!}</div>
            <div class="ashare">
                <b>{{ __('store.ct.share') }}</b>
                <a href="https://www.facebook.com/sharer/sharer.php?u={{ $share }}" target="_blank" rel="noopener" aria-label="Facebook"><x-ico n="fb"/></a>
                <a href="https://wa.me/?text={{ urlencode($title.' '.$post->url()) }}" target="_blank" rel="noopener" aria-label="WhatsApp"><x-ico n="wa"/></a>
                <a href="https://t.me/share/url?url={{ $share }}" target="_blank" rel="noopener" aria-label="Telegram"><x-ico n="tg"/></a>
                <button type="button" data-copy="{{ $post->url() }}" data-done="{{ __('store.copied') }}" aria-label="{{ __('store.copy') }}"><x-ico n="copy"/></button>
            </div>
        </article>
        <aside class="aside2">
            @if ($products->isNotEmpty())
                <div class="pnl">
                    <h3>{{ __('content.blog.products') }}</h3>
                    <div class="aprods">
                        @foreach ($products as $product)
                            @php($img = Storefront::image($product, 160))
                            <a class="aprod" href="{{ $product->url() }}">
                                @if ($img)<img src="{{ $img }}" alt="" width="72" height="72" loading="lazy">@else<span class="noimg"><x-ico n="{{ Storefront::typeIcon($product) }}"/></span>@endif
                                <span><b>{{ t($product->name) }}</b><em>{{ ($product->price() > 0 ? money($product->price()) : __('store.free')) }}</em></span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="pnl anl">
                <div>
                    <x-ico n="mail" class="two"/>
                    <h3>{{ __('store.ct.nl_title') }}</h3>
                    <p class="muted small">{{ __('store.footer.newsletter') }}</p>
                    <form class="nl" method="post" action="{{ route('newsletter.subscribe') }}" data-ajax>
                        @csrf
                        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
                        <input class="f" type="email" name="email" required placeholder="{{ __('store.footer.email_placeholder') }}" aria-label="{{ __('store.footer.email_placeholder') }}" autocomplete="email">
                        <button class="btn wide" type="submit">{{ __('store.footer.subscribe') }}</button>
                        <output class="msg" aria-live="polite"></output>
                    </form>
                </div>
            </div>
        </aside>
    </div>
</section>

@if ($related->isNotEmpty())
    <section class="band lav">
        <div class="wrap">
            <div class="rowb"><h2>{{ __('content.blog.related') }}</h2><a class="lk" href="{{ route('blog.index') }}">{{ __('store.ct.all_posts') }}<x-ico n="arrow"/></a></div>
            <div class="bgrid">@foreach ($related as $item)@include('partials.store.post-card', ['post' => $item])@endforeach</div>
        </div>
    </section>
@endif
@endsection
