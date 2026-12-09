{{-- "Notify me" form for coming-soon and pre-order products (WaitlistController). Needs $p; $big = full-width layout. --}}
@php($wlUser = auth('web')->user())
<form class="wlf @if ($big) big @endif" method="post" action="{{ route('waitlist.store', $p->slug) }}" data-ajax>
    @csrf
    <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
    @if ($big && ! $wlUser)
        <input class="f" name="name" maxlength="120" autocomplete="name" placeholder="{{ __('store.product.your_name') }}" aria-label="{{ __('store.product.your_name') }}">
    @endif
    <input class="f" type="email" name="email" required maxlength="191" autocomplete="email" value="{{ $wlUser?->email }}" placeholder="{{ __('checkout.email') }}" aria-label="{{ __('checkout.email') }}">
    <button class="btn @unless ($big) out @endunless" type="submit"><x-ico n="bell"/>{{ __('store.product.notify_me') }}</button>
    <output class="msg" aria-live="polite">@if (session('status')){{ session('status') }}@endif</output>
</form>
