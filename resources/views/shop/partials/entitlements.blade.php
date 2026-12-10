{{-- Purchased products with their files, course link, external links and licence keys.
     Expects $entitlements (with product.activeFiles), optional $licenses and $showOrder. --}}
@use('App\Support\Storefront')
@php($licenses = $licenses ?? collect())
<div class="dl">
    @forelse ($entitlements as $entitlement)
        @php($product = $entitlement->product)
        <article class="ent">
            <div class="it">
                @include('partials.store.thumb', ['src' => $product ? Storefront::image($product, 96) : null, 'type' => $product?->type ?? 'download', 'w' => 72])
                <div>
                    <b>{{ t($product?->name) }}</b>
                    <div class="muted small">
                        @if ($entitlement->download_limit !== null)
                            {{ __('delivery.downloads_left', ['count' => bn_digits($entitlement->remainingDownloads())]) }} ·
                        @endif
                        {{ $entitlement->expires_at ? __('delivery.available_until', ['date' => bn_digits($entitlement->expires_at->translatedFormat('j F Y'))]) : __('delivery.lifetime') }}
                        @if (! empty($showOrder) && $entitlement->order)
                            · <a class="lk" href="{{ route('account.orders.show', $entitlement->order->number) }}">#{{ $entitlement->order->number }}</a>
                        @endif
                    </div>
                </div>
                @if (! $entitlement->blockReason() && $product?->isCourse())
                    <a class="btn" href="{{ route('learn.start', $product->slug) }}"><x-ico n="play"/>{{ __('learn.start') }}</a>
                @endif
            </div>

            @if ($reason = $entitlement->blockReason())
                <div class="alert">{{ __('delivery.blocked.'.$reason) }}</div>
            @else
                @php($files = $entitlement->files())
                @if ($files->isNotEmpty() || ! empty($product?->external_delivery) || ! $product?->isCourse())
                    <ul class="flist">
                        @if ($files->isNotEmpty())
                            @foreach ($files as $file)
                                <li><x-ico n="dl"/><a href="{{ $entitlement->fileUrl($file) }}" rel="nofollow">{{ $file->name }}@if ($file->version) <small>v{{ $file->version }}</small>@endif</a>@if ($file->isPrivateDrive())<small class="dpriv"><x-ico n="lock"/>{{ __('delivery.drive_private', ['email' => $entitlement->email]) }}</small>@endif<a class="btn out sm" href="{{ $entitlement->fileUrl($file) }}" rel="nofollow" aria-label="{{ __('store.download') }}: {{ $file->name }}"><x-ico n="dl"/>@if ($file->size){{ bn_digits(\Illuminate\Support\Number::fileSize($file->size, 1)) }}@else{{ __('store.download') }}@endif</a></li>
                            @endforeach
                        @elseif ($files->isEmpty() && empty($product?->external_delivery) && ! $product?->isCourse())
                            <li class="muted"><x-ico n="clock"/><span>{{ __('delivery.no_files') }}</span></li>
                        @endif
                        @foreach ($product?->external_delivery ?? [] as $link)
                            @if (! empty($link['url']))
                                <li><x-ico n="out"/><a href="{{ $link['url'] }}" rel="nofollow noopener" target="_blank">{{ $link['label'] ?? $link['url'] }}</a></li>
                            @endif
                        @endforeach
                    </ul>
                @endif
                @if ($note = t($product?->purchase_note))
                    <p class="note-b">{!! nl2br(e($note)) !!}</p>
                @endif
            @endif

            @foreach ($licenses->where('entitlement_id', $entitlement->id) as $license)
                <div class="elic">
                    <span><x-ico n="key"/>{{ __('delivery.license_key') }}</span>
                    <code>{{ $license->key }}</code>
                    <button type="button" class="lk small" data-copy="{{ $license->key }}" data-done="{{ __('store.copied') }}">{{ __('store.copy') }}</button>
                    <span class="muted small">{{ __('delivery.license_state.'.$license->state()) }}</span>
                </div>
            @endforeach
        </article>
    @empty
        <p class="muted c">{{ __('delivery.nothing_yet') }}</p>
    @endforelse
</div>
