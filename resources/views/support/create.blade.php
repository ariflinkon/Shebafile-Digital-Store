{{-- Contact support (SupportController::create): $categories, $orders, $prefill, $allowGuests. --}}
@extends('layouts.app')
@section('title', __('content.support.title'))
@php
    $user = auth('web')->user();
    $canPost = $user || $allowGuests;
    $prefillProduct = ! empty($prefill['product']) ? \App\Models\Product::query()->whereKey((int) $prefill['product'])->first(['id', 'name', 'slug']) : null;
    $oldOrder = old('order_number', $prefill['order'] ?? '');
@endphp

@section('content')
<section class="ph dots">
    <div class="wrap">
        <nav class="bc" aria-label="breadcrumb">
            <a href="{{ route('home') }}">{{ __('store.shop.home') }}</a><x-ico n="right"/>
            @if (feature('knowledge_base') && Route::has('help.index'))<a href="{{ route('help.index') }}">{{ __('content.help.title') }}</a><x-ico n="right"/>@endif
            <span>{{ __('content.support.title') }}</span>
        </nav>
        <h1>{{ __('content.support.title') }}</h1>
        <p class="sub">{{ __('store.ct.support_text') }}</p>
    </div>
</section>

<section class="band coband">
    <div class="wrap colay">
        <div>
            @include('partials.errors')
            @if (! $canPost)
                <div class="pnl"><div>
                    <p class="mb">{{ __('store.ct.login_needed') }}</p>
                    <a class="btn" href="{{ route('login') }}">{{ __('store.login') }}</a>
                </div></div>
            @else
                <form class="pnl" method="post" action="{{ route('support.store') }}" enctype="multipart/form-data" data-once>
                    <h3><i>{{ bn_digits(1) }}</i>{{ __('store.ct.what_about') }}</h3>
                    <div>
                        @csrf
                        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
                        @if ($prefillProduct)
                            <input type="hidden" name="product_id" value="{{ $prefillProduct->id }}">
                            <p class="alert info">{{ __('store.ct.about_product', ['name' => t($prefillProduct->name)]) }}</p>
                        @endif
                        @unless ($user)
                            <div class="g2">
                                <div class="fld"><label class="l" for="name">{{ __('store.ct.your_name') }}</label><input class="f" id="name" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></div>
                                <div class="fld"><label class="l" for="email">{{ __('store.ct.your_email') }}</label><input class="f" id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
                            </div>
                        @endunless
                        <div class="fld">
                            <span class="l">{{ __('store.ct.category') }}</span>
                            <div class="tchips">
                                @foreach ($categories as $key => $label)
                                    <label><input type="radio" name="category" value="{{ $key }}" required @checked(old('category', $prefill['category'] ?? ($loop->last ? $key : null)) === $key)><span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </div>
                        <div class="g2">
                            <div class="fld">
                                <label class="l" for="order_number">{{ __('store.ct.order') }}</label>
                                @if ($orders->isNotEmpty())
                                    <select class="f" id="order_number" name="order_number">
                                        <option value="">{{ __('store.ct.order_none') }}</option>
                                        @foreach ($orders as $order)
                                            <option value="{{ $order->number }}" @selected($oldOrder === $order->number)>{{ $order->number }} · {{ bn_digits($order->created_at->translatedFormat('j M Y')) }} · {{ money($order->total, 'BDT', false) }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input class="f" id="order_number" name="order_number" value="{{ $oldOrder }}" maxlength="40" placeholder="SF-…">
                                @endif
                            </div>
                            <div class="fld"><label class="l" for="subject">{{ __('store.ct.subject') }}</label><input class="f" id="subject" name="subject" value="{{ old('subject') }}" required minlength="4" maxlength="190"></div>
                        </div>
                    </div>
                    <h3><i>{{ bn_digits(2) }}</i>{{ __('store.ct.message') }}</h3>
                    <div>
                        <div class="fld">
                            <label class="l" for="message">{{ __('store.ct.message') }}</label>
                            <textarea class="f" id="message" name="message" rows="7" required minlength="10" maxlength="10000" placeholder="{{ __('store.ct.message_hint') }}">{{ old('message') }}</textarea>
                        </div>
                        <div class="fld">
                            <label class="upl"><x-ico n="clip"/><span><b>{{ __('store.ct.attach') }}</b><small>{{ __('store.ct.attach_hint') }}</small></span><input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.zip" data-files></label>
                            <output class="upl-list small muted"></output>
                        </div>
                        <div class="capt">{{ captcha('support') }}</div>
                        @error('captcha')<p class="err small">{{ $message }}</p>@enderror
                        <button class="btn xl" type="submit"><x-ico n="plane"/>{{ __('store.ct.send') }}</button>
                    </div>
                </form>
            @endif
        </div>
        <aside class="sside">
            <div class="pnl"><div>
                <ul class="chk">
                    <li><x-ico n="clock" class="two"/><span><b>{{ __('store.ct.reply_time') }}</b>{{ __('store.ct.reply_time_text') }}</span></li>
                    <li><x-ico n="mail" class="two"/><span><b>{{ __('store.ct.by_email') }}</b>{{ __('store.ct.by_email_text') }}</span></li>
                    <li><x-ico n="shield" class="two"/><span><b>{{ __('store.ct.safe') }}</b>{{ __('store.ct.safe_text') }}</span></li>
                </ul>
            </div></div>
            @if (feature('knowledge_base') && Route::has('help.index'))
                <a class="hside-cta" href="{{ route('help.index') }}"><x-ico n="book" class="two"/><span><b>{{ __('content.help.title') }}</b>{{ __('store.ct.try_help') }}</span><x-ico n="arrow"/></a>
            @endif
            @if ($user)
                <a class="hside-cta" href="{{ route('account.tickets') }}"><x-ico n="chat" class="two"/><span><b>{{ __('store.acc.tickets') }}</b>{{ __('store.ct.see_tickets') }}</span><x-ico n="arrow"/></a>
            @endif
        </aside>
    </div>
</section>
@endsection
