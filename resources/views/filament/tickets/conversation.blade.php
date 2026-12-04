{{-- Ticket conversation in the admin: customer on the left, staff on the right, internal notes in amber. --}}
@php($messages = $getState())
<div class="sf-thread">
    @foreach ($messages as $message)
        <div @class(['sf-msg', 'sf-msg-staff' => $message->author === 'staff', 'sf-msg-note' => $message->author === 'note'])>
            <div class="sf-msg-head">
                <strong>{{ $message->authorName() }}</strong>
                @if ($message->author === 'note')
                    <span class="sf-msg-tag">{{ __('Internal note') }}</span>
                @endif
                <time datetime="{{ $message->created_at->toIso8601String() }}" title="{{ $message->created_at->format('d M Y, h:i A') }}">{{ $message->created_at->diffForHumans() }}</time>
            </div>
            <div class="sf-msg-body">{!! nl2br(e($message->body)) !!}</div>
            @if ($message->attachments)
                <div class="sf-msg-files">
                    @foreach ($message->attachments as $i => $file)
                        <button type="button" wire:click="downloadAttachment({{ $message->id }}, {{ $i }})" class="sf-msg-file">
                            <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4" />
                            {{ $file['name'] }} <span>({{ number_format(($file['size'] ?? 0) / 1024) }} KB)</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</div>
<style>
    .sf-thread { display: flex; flex-direction: column; gap: .75rem; }
    .sf-msg { border: 1px solid rgb(0 0 0 / .08); border-radius: 4px; padding: .75rem 1rem; max-width: 88%; background: #fff; }
    .dark .sf-msg { background: rgb(255 255 255 / .03); border-color: rgb(255 255 255 / .1); }
    .sf-msg-staff { align-self: flex-end; background: #F6F0FA; border-color: #E4D3EE; }
    .dark .sf-msg-staff { background: rgb(119 16 149 / .18); border-color: rgb(119 16 149 / .4); }
    .sf-msg-note { align-self: flex-end; background: #FFF8E6; border-color: #F3DFA6; }
    .dark .sf-msg-note { background: rgb(245 158 11 / .12); border-color: rgb(245 158 11 / .35); }
    .sf-msg-head { display: flex; gap: .5rem; align-items: baseline; font-size: .8rem; margin-bottom: .35rem; }
    .sf-msg-head time { margin-left: auto; color: rgb(107 114 128); }
    .sf-msg-tag { font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; color: #B45309; }
    .sf-msg-body { font-size: .9rem; line-height: 1.55; overflow-wrap: anywhere; }
    .sf-msg-files { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .6rem; }
    .sf-msg-file { display: inline-flex; gap: .3rem; align-items: center; font-size: .8rem; padding: .25rem .5rem; border: 1px solid rgb(0 0 0 / .12); border-radius: 3px; }
    .sf-msg-file span { color: rgb(107 114 128); }
</style>
