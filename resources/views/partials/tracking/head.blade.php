{{--
    Pixels and tags (Admin → Settings → Tracking). Consent Mode v2: when consent is required,
    ads/analytics storage stays denied until the visitor accepts the cookie banner.
--}}
@php
    $t = fn (string $key) => setting('tracking.'.$key);
    $tracker = app(\App\Services\Tracking\Tracker::class);
    $consentRequired = (bool) $t('consent_required');
    $consent = request()->cookies->get(\App\Services\Tracking\Identity::CONSENT_COOKIE);
    $granted = ! $consentRequired || $consent === 'granted';
    $ga4 = $t('ga4_enabled') ? $t('ga4_measurement_id') : null;
    $gads = $t('gads_id');
    $user = auth('web')->user();
    $page = app(\App\Services\Tracking\PageScripts::class);
    $js = fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
@endphp
@if ($ga4 || $gads || $t('gtm_id'))
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent','default',{ad_storage:'{{ $granted ? 'granted' : 'denied' }}',ad_user_data:'{{ $granted ? 'granted' : 'denied' }}',ad_personalization:'{{ $granted ? 'granted' : 'denied' }}',analytics_storage:'{{ $granted ? 'granted' : 'denied' }}',wait_for_update:500});
</script>
@endif
@if ($gtm = $t('gtm_id'))
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',{!! $js($gtm) !!});</script>
@endif
@if ($ga4 || $gads)
<script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($ga4 ?: $gads) }}"></script>
<script>
gtag('js', new Date());
@if ($ga4) gtag('config', {!! $js($ga4) !!}{!! $user ? ','.$js(['user_id' => (string) $user->id]) : '' !!}); @endif
@if ($gads) gtag('config', {!! $js($gads) !!}, {allow_enhanced_conversions: true}); @endif
</script>
@endif
@if ($t('fb_enabled') && ($pixel = $t('fb_pixel_id')))
<script>
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
@unless ($granted) fbq('consent','revoke'); @endunless
fbq('init', {!! $js((string) $pixel) !!}{!! $user ? ','.$js(array_filter(['em' => $user->email, 'ph' => preg_replace('/\D+/', '', (string) $user->phone) ?: null, 'external_id' => (string) $user->id])) : '' !!});
fbq('track','PageView');
@if ($extraFb = $page->fbPixel()) fbq('init', {!! $js($extraFb) !!}); fbq('trackSingle', {!! $js($extraFb) !!}, 'PageView'); @endif
</script>
@endif
@if ($t('tiktok_enabled') && ($ttPixel = $t('tiktok_pixel_id')))
<script>
!function (w, d, t) {w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie","holdConsent","revokeConsent","grantConsent"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var r="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=r,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var s=d.createElement("script");s.type="text/javascript",s.async=!0,s.src=r+"?sdkid="+e+"&lib="+t;var a=d.getElementsByTagName("script")[0];a.parentNode.insertBefore(s,a)};
@unless ($granted) ttq.holdConsent(); @endunless
ttq.load({!! $js((string) $ttPixel) !!});
@if ($extraTt = $page->tiktokPixel()) ttq.load({!! $js($extraTt) !!}); @endif
@if ($user) ttq.identify({!! $js(array_filter(['email' => hash('sha256', mb_strtolower($user->email)), 'external_id' => hash('sha256', (string) $user->id)])) !!}); @endif
ttq.page();
}(window, document, 'ttq');
</script>
@endif
@if ($granted && ($clarity = $t('clarity_id')))
<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script",{!! $js((string) $clarity) !!});</script>
@endif
@if ($granted && ($hotjar = $t('hotjar_id')))
<script>(function(h,o,t,j,a,r){h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};h._hjSettings={hjid:{{ (int) $hotjar }},hjsv:6};a=o.getElementsByTagName('head')[0];r=o.createElement('script');r.async=1;r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;a.appendChild(r);})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');</script>
@endif
@if ($t('pinterest_enabled') && ($pinTag = $t('pinterest_tag_id')))
<script>
!function(e){if(!window.pintrk){window.pintrk=function(){window.pintrk.queue.push(Array.prototype.slice.call(arguments))};var n=window.pintrk;n.queue=[],n.version="3.0";var t=document.createElement("script");t.async=!0,t.src=e;var r=document.getElementsByTagName("script")[0];r.parentNode.insertBefore(t,r)}}("https://s.pinimg.com/ct/core.js");
pintrk('load', {!! $js((string) $pinTag) !!}{!! $user ? ','.$js(['em' => mb_strtolower($user->email)]) : '' !!});
@unless ($granted) pintrk('setconsent', false); @endunless
pintrk('page');
</script>
@endif
@if ($granted && $t('snapchat_enabled') && ($snapPixel = $t('snapchat_pixel_id')))
<script>
(function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s='script';var r=t.createElement(s);r.async=!0;r.src=n;var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u);})(window,document,'https://sc-static.net/scevent.min.js');
snaptr('init', {!! $js((string) $snapPixel) !!}{!! $user ? ','.$js(['user_email' => mb_strtolower($user->email)]) : '' !!});
snaptr('track', 'PAGE_VIEW');
</script>
@endif
{!! $page->head() !!}
