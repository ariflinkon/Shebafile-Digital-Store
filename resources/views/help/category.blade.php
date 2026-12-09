{{-- Help category (HelpController::category): $category, $articles, $categories. --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@section('title', t($category->name).' · '.__('content.help.title'))
@if (filled(t($category->description)))@section('description', Storefront::excerpt($category->description, 160))@endif

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb">
            <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
            <a href="{{ route('help.index') }}">{{ __('content.help.title') }}</a><x-ico n="right"/><span>{{ t($category->name) }}</span>
        </nav>
        <div class="hhead">
            <i><x-ico n="{{ Storefront::heroIcon($category->icon) }}"/></i>
            <div>
                <h1>{{ t($category->name) }}</h1>
                @if (filled(t($category->description)))<p class="sub">{{ t($category->description) }}</p>@endif
            </div>
        </div>
        @include('help.partials.search')
    </div>
</section>

<section class="band">
    <div class="wrap hlay">
        @include('help.partials.side', ['current' => $category])
        <div>
            <p class="muted mb">{{ __('store.ct.articles_n', ['count' => bn_digits($articles->count())]) }}</p>
            @if ($articles->isEmpty())
                <div class="empty"><x-ico n="book" class="two"/><p>{{ __('store.ct.empty_cat') }}</p></div>
            @else
                <div class="hlist">
                    @foreach ($articles as $article)
                        <a href="{{ $article->url() }}">
                            <b>{{ t($article->title) }}</b>
                            <span>{{ Storefront::excerpt(t($article->body), 150) }}</span>
                            <x-ico n="right"/>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>
@endsection
