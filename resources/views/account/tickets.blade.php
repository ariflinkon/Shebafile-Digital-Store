{{-- Support tickets (SupportController::index): $tickets (paginator). --}}
@extends('layouts.account')
@section('title', __('store.acc.tickets'))
@section('acc_title', __('store.acc.tickets'))
@section('acc_key', 'tickets')

@section('acc_body')
    <div class="rowb">
        <p class="muted">{{ __('store.acc.help_text') }}</p>
        <a class="btn sm" href="{{ route('support.create') }}"><x-ico n="plus"/>{{ __('store.acc.help_cta') }}</a>
    </div>
    @if ($tickets->isEmpty())
        <div class="empty"><x-ico n="chat" class="two"/><p>{{ __('store.tk.empty') }}</p></div>
    @else
        <div class="tbl">
            <table class="stack">
                <thead><tr><th>#</th><th>{{ __('store.tk.subject') }}</th><th>{{ __('store.tk.updated') }}</th><th>{{ __('account.orders.status') }}</th></tr></thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td data-l="#" class="n"><a href="{{ route('support.show', $ticket) }}"><b>{{ $ticket->number }}</b></a></td>
                            <td data-l="{{ __('store.tk.subject') }}"><a href="{{ route('support.show', $ticket) }}">{{ $ticket->subject }}</a></td>
                            <td data-l="{{ __('store.tk.updated') }}" class="n">{{ bn_digits(($ticket->last_reply_at ?? $ticket->updated_at)?->diffForHumans()) }}</td>
                            <td data-l="{{ __('account.orders.status') }}"><span class="pill {{ match ($ticket->status) { 'answered' => 'p-ok', 'closed' => 'p-no', default => 'p-wait' } }}">{{ __('content.support.statuses.'.$ticket->status) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $tickets->links('partials.store.pager') }}
    @endif
@endsection
