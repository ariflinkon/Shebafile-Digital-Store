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
<div id="sf-consent" class="consent" role="dialog" aria-live="polite" aria-label="Cookies">
    <p>{{ __('tracking.consent_text') }}</p>
    <div>
        <button type="button" class="btn out sm" data-consent="denied">{{ __('tracking.consent_reject') }}</button>
        <button type="button" class="btn sm" data-consent="granted">{{ __('tracking.consent_accept') }}</button>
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
{!! app(\App\Services\Tracking\PageScripts::class)->body() !!}
