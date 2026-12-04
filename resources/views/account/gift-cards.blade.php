{{-- Gift cards the customer bought or received (GiftCardController): $cards. --}}
@extends('layouts.account')
@section('title', __('store.acc.gift_cards'))
@section('acc_title', __('store.acc.gift_cards'))
@section('acc_key', 'gift_cards')

@section('acc_body')
    <p class="muted mb">{{ __('affiliates.gift.use_hint') }}</p>
    @forelse ($cards as $card)
        @php($problem = $card->problem())
        <div class="gcard2">
            <div class="gface">
                <span class="glabel"><x-ico n="gift"/>ShebaFile</span>
                <b>{{ money($card->balance, 'BDT', false) }}</b>
                <small>{{ __('store.gc.of', ['amount' => money($card->initial_value, 'BDT', false)]) }}</small>
            </div>
            <div class="gbody">
                <code>{{ $card->code }}</code>
                <button type="button" class="lk small" data-copy="{{ $card->code }}" data-done="{{ __('store.copied') }}">{{ __('store.copy') }}</button>
                <div class="muted small">
                    @if ($problem)<span class="pill p-no">{{ __('checkout.gift_card.'.$problem) }}</span>@else<span class="pill p-ok">{{ __('store.gc.usable') }}</span>@endif
                    @if ($card->expires_at) · {{ __('affiliates.gift.expires', ['date' => bn_digits($card->expires_at->translatedFormat('j F Y'))]) }}@endif
                    @if ($card->recipient_email) · {{ __('store.gc.sent_to', ['email' => $card->recipient_email]) }}@endif
                </div>
                @if ($card->purchaser_id === auth('web')->id() && ! $problem)
                    <details class="gsend" @if ($errors->any() && old('card') == $card->id) open @endif>
                        <summary class="btn out sm"><x-ico n="mail"/>{{ __('store.gc.send') }}</summary>
                        <form method="post" action="{{ route('account.gift-cards.send', $card) }}" class="stack" data-once>@csrf
                            <input type="hidden" name="card" value="{{ $card->id }}">
                            <div class="two-col">
                                <div class="fld"><label class="l" for="gn{{ $card->id }}">{{ __('store.gc.name') }}</label><input class="f" id="gn{{ $card->id }}" name="name" maxlength="120" value="{{ old('name', $card->recipient_name) }}"></div>
                                <div class="fld"><label class="l" for="ge{{ $card->id }}">{{ __('store.gc.email') }} <i>*</i></label><input class="f" id="ge{{ $card->id }}" type="email" name="email" required maxlength="191" value="{{ old('email', $card->recipient_email) }}"></div>
                            </div>
                            <div class="fld"><label class="l" for="gm{{ $card->id }}">{{ __('store.gc.message') }}</label><textarea class="f" id="gm{{ $card->id }}" name="message" rows="3" maxlength="500">{{ old('message', $card->message) }}</textarea></div>
                            <button class="btn sm" type="submit">{{ __('store.gc.send') }}</button>
                        </form>
                    </details>
                @endif
            </div>
        </div>
    @empty
        <div class="empty"><x-ico n="gift" class="two"/><p>{{ __('store.gc.empty') }}</p></div>
    @endforelse
@endsection
