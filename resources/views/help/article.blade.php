{{-- Help article (HelpController::article): $article, $category, $related, $voted. --}}
@extends('layouts.app')
@use('App\Support\Storefront')
@php($seo = $article->seo ?? [])
@section('title', t($seo['title'] ?? null) ?: t($article->title))
@section('description', t($seo['description'] ?? null) ?: Storefront::excerpt(t($article->body), 160))
@if (! empty($seo['noindex']))@section('noindex', '1')@endif

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb">
            <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
            <a href="{{ route('help.index') }}">{{ __('content.help.title') }}</a><x-ico n="right"/>
            <a href="{{ $category->url() }}">{{ t($category->name) }}</a>
        </nav>
        <h1>{{ t($article->title) }}</h1>
        @if ($article->updated_at)<p class="sub small">{{ __('store.ct.updated', ['date' => bn_digits($article->updated_at->translatedFormat('j F Y'))]) }}</p>@endif
    </div>
</section>

<section class="band">
    <div class="wrap hlay">
        <aside class="hside">
            <div class="pnl">
                <h3>{{ t($category->name) }}</h3>
                <nav>
                    <a class="on" href="{{ $article->url() }}" aria-current="page"><x-ico n="book" class="two"/>{{ t($article->title) }}</a>
                    @foreach ($related as $item)
                        <a href="{{ $item->url() }}"><x-ico n="book" class="two"/>{{ t($item->title) }}</a>
                    @endforeach
                </nav>
            </div>
            <a class="hside-cta" href="{{ route('help.index') }}"><x-ico n="book" class="two"/><span><b>{{ __('content.help.title') }}</b>{{ __('store.ct.all_topics') }}</span></a>
        </aside>
        <div>
            <article class="hart">
                <div class="prose">{!! str(t($article->body))->sanitizeHtml() !!}</div>
            </article>
            <div class="hvote" data-vote="{{ route('help.feedback', $article->id) }}">
                @if ($voted)
                    <p><x-ico n="tick"/>{{ __('content.help.thanks') }}</p>
                @else
                    <b>{{ __('content.help.helpful') }}</b>
                    <div class="row">
                        <button class="btn lt sm" type="button" data-helpful="1"><x-ico n="thumb"/>{{ __('store.ct.yes') }}</button>
                        <button class="btn lt sm" type="button" data-helpful="0"><x-ico n="thumb" class="flip"/>{{ __('store.ct.no') }}</button>
                    </div>
                    <output aria-live="polite"></output>
                @endif
            </div>
            <div class="hstill">
                <div><b>{{ __('content.help.still_need_help') }}</b><span class="muted">{{ __('store.ct.need_help_text') }}</span></div>
                <a class="btn" href="{{ route('support.create') }}"><x-ico n="chat"/>{{ __('content.help.contact') }}</a>
            </div>
        </div>
    </div>
</section>
@endsection
