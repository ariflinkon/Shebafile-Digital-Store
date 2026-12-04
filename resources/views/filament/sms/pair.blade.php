@if($device->channel === 'whatsapp')
    {{-- A WhatsApp server pairs with a code typed into its own setup, not by scanning: a QR here would invite scanning it with
         WhatsApp's "Linked devices", which cannot read it. --}}
    <div style="display:grid;gap:.9rem;text-align:center">
        <p style="font-size:.9rem;opacity:.8">Enter this code in <strong>your WhatsApp server</strong> (its setup screen or config), together with the server address.</p>
        <p style="font-family:ui-monospace,monospace;font-size:1.8rem;font-weight:700;letter-spacing:.12em">{{ $code }}</p>
        <p style="font-size:.85rem;opacity:.75">Server address: <span style="font-family:ui-monospace,monospace">{{ $server }}</span></p>
        <p style="font-size:.85rem;border-radius:10px;padding:.7rem .9rem;background:rgb(234 179 8 / .12);text-align:left">
            This code is <strong>not</strong> for the WhatsApp app on your phone. In WhatsApp → Linked devices you scan the QR that <em>your WhatsApp server</em> shows,
            which links your number to the server. This code then links the server to {{ parse_url($server, PHP_URL_HOST) }}.
        </p>
        <p style="font-size:.8rem;opacity:.7">The code works once and expires in {{ $minutes }} minutes.@if($device->isPaired()) Pairing replaces the server that is paired now.@endif</p>
    </div>
@else
<div style="display:grid;gap:1rem;justify-items:center;text-align:center">
    <div style="width:240px;height:240px;background:#fff;padding:8px;border-radius:12px">{!! $svg !!}</div>
    <div>
        <p style="font-size:.85rem;opacity:.7">Open the <strong>SMS app</strong> (the GeckoX app) on the Android phone → <strong>Add website</strong> → scan this code. Or type:</p>
        <p style="margin-top:.5rem;font-family:ui-monospace,monospace;font-size:1.6rem;font-weight:700;letter-spacing:.12em">{{ $code }}</p>
        <p style="margin-top:.25rem;font-size:.8rem;opacity:.7">Server: <span style="font-family:ui-monospace,monospace">{{ $server }}</span></p>
        <p style="margin-top:.75rem;font-size:.8rem;opacity:.7">Not for WhatsApp or the phone camera: only the SMS app reads it. The code works once and expires in {{ $minutes }} minutes.@if($device->isPaired()) Pairing replaces the phone that is paired now.@endif</p>
    </div>
</div>
@endif
