{{-- Events queued by the server (AddToCart, InitiateCheckout, Purchase …), with the same event_id the server sends. --}}
@php
    $tracker = app(\App\Services\Tracking\Tracker::class);
    $events = $tracker->pullBrowserEvents();
    $purchase = collect($events)->firstWhere('event', 'Purchase');
@endphp
@if ($events && $tracker->anyBrowser())
<script>
@if ($purchase && ! empty($purchase['data']['customer']))
{{-- Enhanced conversions: gtag hashes these in the browser before sending. --}}
if (typeof gtag === 'function') { gtag('set', 'user_data', {!! json_encode((object) array_filter(['email' => $purchase['data']['customer']['email'] ?? null, 'phone_number' => $purchase['data']['customer']['phone'] ?? null]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}); }
@endif
{!! $tracker->browserScript($events) !!}
</script>
@endif
@if (setting('tracking.consent_required') && ! request()->cookies->has(\App\Services\Tracking\Identity::CONSENT_COOKIE))
<div id="sf-consent" role="dialog" aria-live="polite" style="position:fixed;inset:auto 16px 16px 16px;max-width:560px;margin:0 auto;background:#fff;color:#1B1356;border-radius:8px;box-shadow:0 8px 30px rgb(27 19 86 / .2);padding:16px;z-index:9999;font-size:14px">
    <p style="margin:0 0 12px">{{ __('tracking.consent_text') }}</p>
    <div style="display:flex;gap:8px;justify-content:flex-end">
        <button type="button" data-consent="denied" style="padding:8px 14px;border:1px solid #d8cde6;border-radius:6px;background:#fff;cursor:pointer">{{ __('tracking.consent_reject') }}</button>
        <button type="button" data-consent="granted" style="padding:8px 14px;border:0;border-radius:6px;background:#771095;color:#fff;cursor:pointer">{{ __('tracking.consent_accept') }}</button>
    </div>
</div>
<script>
document.querySelectorAll('#sf-consent [data-consent]').forEach(function (b) { b.addEventListener('click', function () {
    var v = b.getAttribute('data-consent'), g = v === 'granted' ? 'granted' : 'denied';
    document.cookie = '{{ \App\Services\Tracking\Identity::CONSENT_COOKIE }}=' + v + ';path=/;max-age=31536000;SameSite=Lax';
    if (typeof gtag === 'function') gtag('consent', 'update', {ad_storage: g, ad_user_data: g, ad_personalization: g, analytics_storage: g});
    if (v === 'granted') { if (window.fbq) fbq('consent', 'grant'); if (window.ttq) ttq.grantConsent(); } else if (window.ttq) { ttq.revokeConsent(); }
    document.getElementById('sf-consent').remove();
}); });
</script>
@endif
