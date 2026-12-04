{{-- Course player (Learn\CourseController::lesson): $product, $lesson, $curriculum, $enrollment, $progress, $previous, $next, $certificate, $watermark. --}}
@extends('layouts.app')
@section('title', t($lesson->title).' · '.t($product->name))
@section('noindex', '1')

@section('content')
<section class="lband">
    <div class="wrap lp">
        <div class="lmain">
            <nav class="bc dark" aria-label="breadcrumb">
                <a href="{{ $enrollment ? route('account.courses') : $product->url() }}">{{ t($product->name) }}</a>
                @if ($progress)<span class="lprog"><span class="bar"><i style="width:{{ $progress['percent'] }}%"></i></span>{{ __('learn.progress', ['done' => bn_digits($progress['done']), 'total' => bn_digits($progress['total']), 'percent' => bn_digits($progress['percent'])]) }}</span>@endif
            </nav>
            @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
            @include('partials.errors')

            @if ($lesson->type === 'video' && ($player = $lesson->playerUrl()))
                <div class="player">
                    @if ($lesson->video_provider === 'upload')
                        <video src="{{ $player }}" controls controlslist="nodownload" disablepictureinpicture preload="metadata" oncontextmenu="return false"></video>
                    @else
                        <iframe src="{{ $player }}" title="{{ t($lesson->title) }}" allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    @endif
                    @if ($watermark)
                        {{-- Visible owner mark discourages screen recording and sharing. --}}
                        <div class="wm" aria-hidden="true">{{ $watermark }}</div>
                    @endif
                </div>
            @endif

            <h1 class="ltitle">{{ t($lesson->title) }}</h1>

            <div class="lnav">
                @if ($previous)<a class="btn out sm" href="{{ route('learn.lesson', [$product->slug, $previous->id]) }}"><x-ico n="left"/>{{ __('learn.previous') }}</a>@endif
                @if ($enrollment)
                    @php($done = in_array($lesson->id, $progress['completed'], true))
                    <form method="post" action="{{ route('learn.complete', [$product->slug, $lesson->id]) }}">@csrf
                        <input type="hidden" name="completed" value="{{ $done ? 0 : 1 }}">
                        <button @class(['btn sm', 'out' => $done]) type="submit"><x-ico n="check"/>{{ $done ? __('learn.mark_not_done') : __('learn.mark_done') }}</button>
                    </form>
                @endif
                @if ($next)<a class="btn out sm" href="{{ route('learn.lesson', [$product->slug, $next->id]) }}">{{ __('learn.next') }}<x-ico n="right"/></a>@endif
            </div>

            @if ($content = t($lesson->content))
                <div class="prose">{!! str($content)->sanitizeHtml() !!}</div>
            @endif

            @if ($lesson->file && $enrollment)
                <a class="btn out mt-s" href="{{ $enrollment->fileUrl($lesson->file) }}" rel="nofollow"><x-ico n="dl"/>{{ __('learn.download_resource', ['name' => $lesson->file->name]) }}</a>
            @endif
            @if ($certificate)
                <div class="claim mt-s"><x-ico n="cert" class="two"/><div><b>{{ __('learn.certificate_title') }}</b></div><a class="btn" href="{{ route('certificate.show', $certificate) }}">{{ __('learn.view_certificate') }}</a></div>
            @endif
            @unless ($enrollment)
                <div class="claim mt-s"><x-ico n="lock" class="two"/><div><b>{{ t($product->name) }}</b><p class="muted">{{ __('learn.not_enrolled') }}</p></div><a class="btn" href="{{ $product->url() }}#order">{{ __('learn.buy') }}</a></div>
            @endunless
        </div>

        <aside class="lside">
            <h2>{{ __('learn.curriculum') }}</h2>
            @foreach ($curriculum as $gi => $group)
                <details class="mod" open>
                    @if ($group['section'])<summary><span class="n">{{ bn_digits($gi + 1) }}</span>{{ t($group['section']->title) }}</summary>@endif
                    <ol>
                        @foreach ($group['lessons'] as $item)
                            @php($open = $enrollment ? $item->isOpenFor($enrollment->created_at) : $item->is_preview)
                            @php($isDone = $progress && in_array($item->id, $progress['completed'], true))
                            <li @class(['cur' => $item->id === $lesson->id, 'done' => $isDone])>
                                <x-ico n="{{ $isDone ? 'tick' : ($open ? 'play' : 'lock') }}"/>
                                @if ($open)
                                    <a href="{{ route('learn.lesson', [$product->slug, $item->id]) }}" @if ($item->id === $lesson->id) aria-current="page" @endif>{{ t($item->title) }}</a>
                                @else
                                    <span class="muted">{{ t($item->title) }}@if ($enrollment) <small>· {{ __('learn.opens_on', ['date' => bn_digits($item->opensAt($enrollment->created_at)->translatedFormat('j F Y'))]) }}</small>@endif</span>
                                @endif
                                @if (! $enrollment && $item->is_preview)<em>{{ __('learn.free_preview') }}</em>@elseif ($item->duration_minutes)<span>{{ bn_digits($item->duration_minutes) }}′</span>@endif
                            </li>
                        @endforeach
                    </ol>
                </details>
            @endforeach
        </aside>
    </div>
</section>
@endsection
