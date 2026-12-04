{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('account.dashboard.courses'))
@section('content')
<div class="card wide">
    <p><a href="{{ route('account.dashboard') }}">← {{ __('account.dashboard.title') }}</a></p>
    <h1>{{ __('account.dashboard.courses') }}</h1>
    @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
    @include('partials.errors')
    @forelse ($courses as $course)
        <div class="tile" style="margin-top:12px;background:#faf7fd">
            <strong>{{ t($course['product']->name) }}</strong>
            <div class="muted">{{ __('learn.progress', ['done' => $course['progress']['done'], 'total' => $course['progress']['total'], 'percent' => $course['progress']['percent']]) }}</div>
            <div style="height:6px;background:#e6dcf0;border-radius:3px;margin:8px 0"><div style="height:6px;width:{{ $course['progress']['percent'] }}%;background:var(--sf-purple);border-radius:3px"></div></div>
            <a href="{{ route('learn.start', $course['product']->slug) }}">{{ $course['progress']['done'] ? __('learn.continue') : __('learn.start') }}</a>
            @if ($course['certificate']) · <a href="{{ route('certificate.show', $course['certificate']) }}">{{ __('learn.view_certificate') }}</a>@endif
        </div>
    @empty
        <p class="muted">{{ __('learn.no_courses') }}</p>
    @endforelse
</div>
@endsection
