{{-- Tools home (ToolController::index): $tools = active tools (arrays), $free = free products. --}}
@extends('layouts.app')
@section('title', __('store.tools.title'))
@section('description', __('store.tools.lead'))

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb"><a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/><span>{{ __('store.tools.menu') }}</span></nav>
        <h1>{{ __('store.tools.h1') }}</h1>
        <p class="sub">{{ __('store.tools.lead') }}</p>
    </div>
</section>

<section class="band lav">
    <div class="wrap">
        @include('tools.cards')
    </div>
</section>

@if ($free->isNotEmpty())
    <section class="band">
        <div class="wrap">
            <h2 class="c">{{ __('store.tools.downloads') }}</h2>
            <p class="lead c">{{ __('store.tools.downloads_text') }}</p>
            <div class="grid">
                @foreach ($free as $p)
                    <x-product-card :product="$p"/>
                @endforeach
            </div>
        </div>
    </section>
@endif
@endsection
