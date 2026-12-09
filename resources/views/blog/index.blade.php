{{-- Blog listing (BlogController::index): $posts (paginator), $category (nullable), $categories (posts_count), $featured, $search. --}}
@extends('layouts.app')
@php
    $title = $category ? t($category->name) : ($search !== '' ? __('store.ct.results_for', ['term' => $search]) : __('content.blog.title'));
    $intro = $category ? \App\Support\Storefront::excerpt($category->description, 220) : __('store.ct.blog_text');
    $featuredIds = $featured->pluck('id');
@endphp
@section('title', $title)
@if ($intro)@section('description', $intro)@endif
@if ($search !== '' || $posts->currentPage() > 1)@section('noindex', '1')@endif

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb">
            <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
            @if ($category || $search !== '')<a href="{{ route('blog.index') }}">{{ __('content.blog.title') }}</a><x-ico n="right"/><span>{{ $title }}</span>@else<span>{{ __('content.blog.title') }}</span>@endif
        </nav>
        <h1>{{ $title }}</h1>
        @if ($intro)<p class="sub">{{ $intro }}</p>@endif
        <form class="psr" action="{{ route('blog.index') }}" method="get" role="search">
            <x-ico n="search"/>
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('store.ct.search_blog') }}" aria-label="{{ __('store.ct.search_blog') }}">
            <button class="btn" type="submit">{{ __('store.search') }}</button>
        </form>
        @if ($categories->where('posts_count', '>', 0)->isNotEmpty())
            <div class="cattabs">
                <a href="{{ route('blog.index') }}" @class(['on' => ! $category && $search === ''])><x-ico n="grid"/>{{ __('store.ct.all_posts') }}</a>
                @foreach ($categories->where('posts_count', '>', 0) as $cat)
                    <a href="{{ $cat->url() }}" @class(['on' => $category?->is($cat)])>{{ t($cat->name) }} <small>{{ bn_digits($cat->posts_count) }}</small></a>
                @endforeach
            </div>
        @endif
    </div>
</section>

<section class="band">
    <div class="wrap">
        @if ($featured->isNotEmpty())
            <div class="pfeat">
                @include('partials.store.post-card', ['post' => $featured->first(), 'big' => true])
                @if ($featured->count() > 1)
                    <div class="pfside">
                        @foreach ($featured->slice(1) as $post)@include('partials.store.post-card', ['post' => $post, 'big' => false])@endforeach
                    </div>
                @endif
            </div>
        @endif
        @php($list = $posts->getCollection()->reject(fn ($p) => $featuredIds->contains($p->id)))
        @if ($list->isNotEmpty())
            @if ($featured->isNotEmpty())<h2 class="sec-h">{{ __('store.ct.latest') }}</h2>@endif
            <div class="bgrid">@foreach ($list as $post)@include('partials.store.post-card', ['post' => $post])@endforeach</div>
        @elseif ($featured->isEmpty())
            <div class="empty"><x-ico n="news" class="two"/><p>{{ __('store.ct.no_posts') }}</p>@if ($search !== '' || $category)<a class="btn out sm" href="{{ route('blog.index') }}">{{ __('store.ct.all_posts') }}</a>@endif</div>
        @endif
        {{ $posts->links('partials.store.pager') }}
    </div>
</section>
@endsection
