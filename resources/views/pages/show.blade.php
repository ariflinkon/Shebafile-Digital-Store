{{-- Static page (PageController::show): $page, $blocks (resolved).
     template: default (title band + blocks), full_width (blocks only), landing (blocks only, header without menus). --}}
@extends('layouts.app')
@php
    $seo = $page->seo ?? [];
    $tpl = in_array($page->template, ['default', 'full_width', 'landing'], true) ? $page->template : 'default';
    $pageTitle = t($page->title);
@endphp
@section('title', t($seo['title'] ?? null) ?: $pageTitle)
@if (filled(t($seo['description'] ?? null)))@section('description', t($seo['description']))@endif
@if (! empty($seo['noindex']))@section('noindex', '1')@endif
@if ($tpl === 'landing')@section('bare_header', '1')@endif

@section('content')
    @if ($tpl === 'default')
        <section class="ph dots">
            <div class="wrap">
                <nav class="bc" aria-label="breadcrumb"><a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/><span>{{ $pageTitle }}</span></nav>
                <h1>{{ $pageTitle }}</h1>
            </div>
        </section>
    @endif
    <div @class(['pgb', 'pg-default' => $tpl === 'default'])>
        @forelse ($blocks as $b)
            @include('blocks.'.$b['type'], ['block' => $b['data'], 'id' => $b['id'], 'context' => null])
        @empty
            <section class="band"><div class="wrap"><div class="empty"><x-ico n="news" class="two"/><p>{{ __('store.ct.page_empty') }}</p></div></div></section>
        @endforelse
    </div>
@endsection
