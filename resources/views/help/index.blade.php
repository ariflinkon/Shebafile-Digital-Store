{{-- Help center home (HelpController::index): $categories (articles_count), $popular. --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@section('title', __('content.help.title'))
@section('description', __('store.ct.help_text'))

@section('content')
<section class="ph dots hhero">
    <div class="wrap c">
        <nav class="bc" aria-label="breadcrumb"><a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/><span>{{ __('content.help.title') }}</span></nav>
        <h1>{{ __('store.ct.help_h1') }}</h1>
        <p class="sub">{{ __('store.ct.help_text') }}</p>
        @include('help.partials.search', ['autofocus' => false])
    </div>
</section>

<section class="band">
    <div class="wrap">
        @if ($categories->isEmpty())
            <div class="empty"><x-ico n="book" class="two"/><p>{{ __('store.ct.empty_cat') }}</p></div>
        @else
            <div class="hcats">
                @foreach ($categories as $cat)
                    <a class="hcat" href="{{ $cat->url() }}">
                        <i><x-ico n="{{ Storefront::heroIcon($cat->icon) }}" class="two"/></i>
                        <b>{{ t($cat->name) }}</b>
                        @if (filled(t($cat->description)))<span>{{ Storefront::excerpt($cat->description, 110) }}</span>@endif
                        <small>{{ __('store.ct.articles_n', ['count' => bn_digits($cat->articles_count)]) }}<x-ico n="arrow"/></small>
                    </a>
                @endforeach
            </div>
        @endif

        @if ($popular->isNotEmpty())
            <h2 class="sec-h">{{ __('content.help.popular') }}</h2>
            <div class="hpop">
                @foreach ($popular as $article)
                    <a href="{{ $article->url() }}"><x-ico n="book"/><span><b>{{ t($article->title) }}</b><small>{{ t($article->category?->name) }}</small></span><x-ico n="right"/></a>
                @endforeach
            </div>
        @endif
    </div>
</section>
@include('help.partials.contact')
@endsection
