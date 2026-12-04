{{-- Course page someone cannot open yet (not enrolled, or a drip lesson). --}}
@extends('layouts.app')
@section('title', t($product->name))
@section('noindex', '1')

@section('content')
<section class="band authband">
    <div class="wrap">
        <div class="cempty pnl" style="padding:36px 24px">
            <x-ico n="{{ $reason === 'drip' ? 'clock' : 'lock' }}" class="two"/>
            <h1>{{ t($product->name) }}</h1>
            @if ($reason === 'drip')
                <p>{{ __('learn.drip_locked', ['date' => bn_digits($opensAt->translatedFormat('j F Y'))]) }}</p>
                <a class="btn out" href="{{ route('learn.start', $product->slug) }}">{{ __('learn.continue') }}</a>
            @else
                <p>{{ __('learn.not_enrolled') }}</p>
                <a class="btn" href="{{ route('buy', $product->id) }}">{{ __('learn.buy') }}</a>
            @endif
        </div>
    </div>
</section>
@endsection
