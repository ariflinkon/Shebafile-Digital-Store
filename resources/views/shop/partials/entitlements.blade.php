{{-- Functional placeholder; the storefront design replaces the markup.
     Expects $entitlements (with product.activeFiles) and optional $licenses. --}}
@php($licenses = $licenses ?? collect())
@forelse ($entitlements as $entitlement)
    <div class="tile" style="margin-top:12px;background:#faf7fd">
        <strong>{{ t($entitlement->product?->name) }}</strong>
        <div class="muted">
            @if ($entitlement->download_limit !== null)
                {{ __('delivery.downloads_left', ['count' => $entitlement->remainingDownloads()]) }} ·
            @endif
            {{ $entitlement->expires_at ? __('delivery.available_until', ['date' => $entitlement->expires_at->translatedFormat('j F Y')]) : __('delivery.lifetime') }}
            @if (! empty($showOrder) && $entitlement->order)
                · <a href="{{ route('account.orders.show', $entitlement->order->number) }}">#{{ $entitlement->order->number }}</a>
            @endif
        </div>

        @if ($reason = $entitlement->blockReason())
            <div class="alert" style="margin:8px 0 0">{{ __('delivery.blocked.'.$reason) }}</div>
        @else
            @if ($entitlement->product?->isCourse())
                <p style="margin:8px 0 0"><a class="btn" style="width:auto;margin:0" href="{{ route('learn.start', $entitlement->product->slug) }}">{{ __('learn.start') }}</a></p>
            @endif
            <ul style="margin:8px 0 0;padding-inline-start:18px">
                @forelse ($entitlement->product?->activeFiles ?? [] as $file)
                    <li>
                        <a href="{{ $entitlement->fileUrl($file) }}" rel="nofollow">{{ $file->name }}</a>
                        @if ($file->version)<span class="muted">v{{ $file->version }}</span>@endif
                        @if ($file->size)<span class="muted">· {{ \Illuminate\Support\Number::fileSize($file->size, 1) }}</span>@endif
                    </li>
                @empty
                    @if (empty($entitlement->product?->external_delivery) && ! $entitlement->product?->isCourse())
                        <li class="muted">{{ __('delivery.no_files') }}</li>
                    @endif
                @endforelse
                @foreach ($entitlement->product?->external_delivery ?? [] as $link)
                    @if (! empty($link['url']))
                        <li><a href="{{ $link['url'] }}" rel="nofollow noopener" target="_blank">{{ $link['label'] ?? $link['url'] }}</a></li>
                    @endif
                @endforeach
            </ul>
            @if ($note = t($entitlement->product?->purchase_note))
                <p class="muted" style="margin:8px 0 0">{!! nl2br(e($note)) !!}</p>
            @endif
        @endif

        @foreach ($licenses->where('entitlement_id', $entitlement->id) as $license)
            <div style="margin-top:8px">
                {{ __('delivery.license_key') }}: <code style="user-select:all">{{ $license->key }}</code>
                <span class="muted">· {{ __('delivery.license_state.'.$license->state()) }}</span>
            </div>
        @endforeach
    </div>
@empty
    <p class="muted">{{ __('delivery.nothing_yet') }}</p>
@endforelse
