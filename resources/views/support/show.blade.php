{{-- Ticket conversation (SupportController::show): $ticket (order, product), $messages, $token. --}}
@extends('layouts.app')
@section('title', __('store.ct.ticket', ['number' => $ticket->number]))
@section('noindex', '1')
@php
    $pill = match ($ticket->status) { 'answered' => 'p-ok', 'closed' => 'p-no', default => 'p-wait' };
    $tokenQs = $token ? ['token' => $token] : [];
@endphp

@section('content')
<section class="ph dots">
    <div class="wrap narrow">
        <nav class="bc" aria-label="breadcrumb">
            <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
            @auth('web')<a href="{{ route('account.tickets') }}">{{ __('store.acc.tickets') }}</a>@else<a href="{{ route('support.create') }}">{{ __('content.support.title') }}</a>@endauth
            <x-ico n="right"/><span>{{ $ticket->number }}</span>
        </nav>
        <h1 class="acch">{{ $ticket->subject }}</h1>
        <div class="tmeta">
            <span class="pill {{ $pill }}">{{ __('content.support.statuses.'.$ticket->status) }}</span>
            <span>{{ __('store.ct.ticket', ['number' => $ticket->number]) }}</span>
            <span>{{ __('content.support.categories.'.$ticket->category) }}</span>
            <span>{{ __('store.ct.opened', ['date' => bn_digits($ticket->created_at->translatedFormat('j M Y, g:i A'))]) }}</span>
            @if ($ticket->order)<span><x-ico n="receipt"/>{{ $ticket->order->number }}</span>@endif
            @if ($ticket->product)<a href="{{ $ticket->product->url() }}"><x-ico n="cube"/>{{ t($ticket->product->name) }}</a>@endif
        </div>
    </div>
</section>

<section class="band coband">
    <div class="wrap narrow">
        @include('partials.errors')
        @if ($token && ! auth('web')->check())<p class="alert info"><x-ico n="info"/> {{ __('store.ct.save_link') }}</p>@endif

        <ol class="thread">
            @foreach ($messages as $m)
                <li @class(['msg', 'staff' => $m->isFromStaff()])>
                    <i class="av" aria-hidden="true">{{ mb_strtoupper(mb_substr($m->authorName(), 0, 1)) }}</i>
                    <div class="mb2">
                        <div class="mh2"><b>{{ $m->isFromStaff() ? $m->authorName().' · '.__('content.support.team') : $m->authorName() }}</b><time datetime="{{ $m->created_at->toIso8601String() }}" title="{{ bn_digits($m->created_at->translatedFormat('j M Y, g:i A')) }}">{{ bn_digits($m->created_at->diffForHumans()) }}</time></div>
                        <div class="mbody">{!! nl2br(e($m->body)) !!}</div>
                        @if (! empty($m->attachments))
                            <div class="matt">
                                @foreach ($m->attachments as $i => $file)
                                    <a href="{{ route('support.attachment', [$ticket, $m, $i] + $tokenQs) }}"><x-ico n="clip"/>{{ $file['name'] ?? 'file' }}@if (! empty($file['size']))<small>{{ bn_digits(\Illuminate\Support\Number::fileSize($file['size'], 0)) }}</small>@endif</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>

        <form class="pnl treply" id="reply" method="post" action="{{ route('support.reply', $ticket) }}" enctype="multipart/form-data" data-once>
            <h3><x-ico n="pen" class="two"/>{{ __('store.ct.reply') }}</h3>
            <div>
                @csrf
                @if ($token)<input type="hidden" name="token" value="{{ $token }}">@endif
                @if ($ticket->status === 'closed')<p class="alert info">{{ __('store.ct.closed_note') }}</p>@endif
                <div class="fld"><label class="l sr" for="message">{{ __('store.ct.reply') }}</label><textarea class="f" id="message" name="message" rows="5" required minlength="2" maxlength="10000">{{ old('message') }}</textarea></div>
                <div class="rowb">
                    <div>
                        <label class="upl sm"><x-ico n="clip"/><span><b>{{ __('store.ct.attach') }}</b><small>{{ __('store.ct.attach_hint') }}</small></span><input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.zip" data-files></label>
                        <output class="upl-list small muted"></output>
                    </div>
                    <button class="btn" type="submit"><x-ico n="plane"/>{{ __('store.ct.send_reply') }}</button>
                </div>
            </div>
        </form>
    </div>
</section>
@endsection
