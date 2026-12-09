{{-- Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', t($lesson->title).' · '.t($product->name))
@push('head')<meta name="robots" content="noindex, nofollow">@endpush
@section('content')
<div style="display:grid;grid-template-columns:minmax(0,1fr);gap:16px">
    <div class="card wide" style="max-width:none;margin:0">
        <p class="muted"><a href="{{ $enrollment ? route('account.courses') : route('home') }}">{{ t($product->name) }}</a>
            @if ($progress) · {{ __('learn.progress', ['done' => $progress['done'], 'total' => $progress['total'], 'percent' => $progress['percent']]) }}@endif</p>
        @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
        @include('partials.errors')
        <h1 style="margin-top:0">{{ t($lesson->title) }}</h1>

        @if ($lesson->type === 'video' && ($player = $lesson->playerUrl()))
            <div style="position:relative;aspect-ratio:16/9;background:#000;border-radius:8px;overflow:hidden">
                @if ($lesson->video_provider === 'upload')
                    <video src="{{ $player }}" controls controlslist="nodownload" disablepictureinpicture preload="metadata"
                           oncontextmenu="return false" style="width:100%;height:100%"></video>
                @else
                    <iframe src="{{ $player }}" title="{{ t($lesson->title) }}" style="width:100%;height:100%;border:0"
                            allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen loading="lazy"
                            referrerpolicy="strict-origin-when-cross-origin"></iframe>
                @endif
                @if ($watermark)
                    {{-- Visible owner mark discourages screen recording and sharing. --}}
                    <div aria-hidden="true" style="position:absolute;inset:auto 12px 48px auto;color:#fff;opacity:.35;font-size:12px;pointer-events:none;user-select:none">{{ $watermark }}</div>
                @endif
            </div>
        @endif

        @if ($content = t($lesson->content))
            <div style="margin-top:16px">{!! str($content)->sanitizeHtml() !!}</div>
        @endif

        @if ($lesson->file && $enrollment)
            <p><a class="btn outline" style="width:auto" href="{{ $enrollment->fileUrl($lesson->file) }}" rel="nofollow">{{ __('learn.download_resource', ['name' => $lesson->file->name]) }}</a></p>
        @endif

        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px;align-items:center">
            @if ($previous)<a class="btn outline" style="width:auto;margin:0" href="{{ route('learn.lesson', [$product->slug, $previous->id]) }}">← {{ __('learn.previous') }}</a>@endif
            @if ($enrollment)
                @php($done = in_array($lesson->id, $progress['completed'], true))
                <form method="post" action="{{ route('learn.complete', [$product->slug, $lesson->id]) }}" style="margin:0">@csrf
                    <input type="hidden" name="completed" value="{{ $done ? 0 : 1 }}">
                    <button class="btn" style="width:auto;margin:0" type="submit">{{ $done ? __('learn.mark_not_done') : __('learn.mark_done') }}</button>
                </form>
            @endif
            @if ($next)<a class="btn outline" style="width:auto;margin:0" href="{{ route('learn.lesson', [$product->slug, $next->id]) }}">{{ __('learn.next') }} →</a>@endif
        </div>
        @if ($certificate)
            <p style="margin-top:12px"><a href="{{ route('certificate.show', $certificate) }}">{{ __('learn.view_certificate') }}</a></p>
        @endif
    </div>

    <div class="card wide" style="max-width:none;margin:0">
        <h2 style="margin-top:0">{{ __('learn.curriculum') }}</h2>
        @foreach ($curriculum as $group)
            @if ($group['section'])<h3 style="margin-bottom:4px">{{ t($group['section']->title) }}</h3>@endif
            <ol style="margin:0 0 8px;padding-inline-start:20px">
                @foreach ($group['lessons'] as $item)
                    @php($open = $enrollment ? $item->isOpenFor($enrollment->created_at) : $item->is_preview)
                    <li @if ($item->id === $lesson->id) style="font-weight:600" @endif>
                        @if ($progress && in_array($item->id, $progress['completed'], true))✓ @endif
                        @if ($open)
                            <a href="{{ route('learn.lesson', [$product->slug, $item->id]) }}">{{ t($item->title) }}</a>
                        @else
                            <span class="muted">🔒 {{ t($item->title) }}</span>
                        @endif
                        @if ($item->duration_minutes)<span class="muted">· {{ __('learn.minutes', ['count' => $item->duration_minutes]) }}</span>@endif
                        @if (! $enrollment && $item->is_preview)<span class="muted">· {{ __('learn.free_preview') }}</span>@endif
                        @if ($enrollment && ! $open)<span class="muted">· {{ __('learn.opens_on', ['date' => $item->opensAt($enrollment->created_at)->translatedFormat('j F Y')]) }}</span>@endif
                    </li>
                @endforeach
            </ol>
        @endforeach
    </div>
</div>
@endsection
