{{-- Live link status of the built-in WhatsApp server. Polls while open, so a new QR shows up by itself. --}}
<div wire:poll.3s style="display:grid;gap:1rem;justify-items:center;text-align:center">
    @if($state === 'connected')
        <div style="font-size:2.4rem;line-height:1">✅</div>
        <p style="font-size:1rem;font-weight:600">WhatsApp is linked</p>
        <p style="font-size:.9rem;opacity:.75">Sending from <span style="font-family:ui-monospace,monospace">{{ $device->phone_number ?: '—' }}</span>. Messages in the WhatsApp outbox go out from this number.</p>
    @elseif($state === 'qr' && $svg)
        <div style="width:264px;height:264px;background:#fff;padding:8px;border-radius:12px">{!! $svg !!}</div>
        <ol style="font-size:.88rem;text-align:left;display:grid;gap:.3rem;list-style:decimal;padding-left:1.2rem">
            <li>Open <strong>WhatsApp</strong> on the phone with the number you want to send from.</li>
            <li>Tap <strong>⋮ (or Settings) → Linked devices → Link a device</strong>.</li>
            <li>Point the phone at this QR code.</li>
        </ol>
        <p style="font-size:.8rem;opacity:.65">The code changes every 20 seconds; this window shows the newest one.</p>
    @elseif($state === 'code' && $device->link_code)
        <p style="font-family:ui-monospace,monospace;font-size:2rem;font-weight:700;letter-spacing:.14em">{{ trim(chunk_split($device->link_code, 4, '-'), '-') }}</p>
        <ol style="font-size:.88rem;text-align:left;display:grid;gap:.3rem;list-style:decimal;padding-left:1.2rem">
            <li>Open <strong>WhatsApp</strong> on the phone with number <span style="font-family:ui-monospace,monospace">{{ $device->link_phone }}</span>.</li>
            <li>Tap <strong>Linked devices → Link a device → Link with phone number instead</strong>.</li>
            <li>Type this code.</li>
        </ol>
    @elseif($state === 'no_node')
        <p style="font-size:.9rem;border-radius:10px;padding:.8rem 1rem;background:rgb(239 68 68 / .1);text-align:left">
            The hosting has no Node.js 20+, which the WhatsApp server needs. Ask the host to enable Node.js 22 (on Hostinger it is in /opt/alt/alt-nodejs22).
        </p>
    @elseif($state === 'no_runner')
        <div style="font-size:.88rem;border-radius:10px;padding:.8rem 1rem;background:rgb(234 179 8 / .12);text-align:left;display:grid;gap:.4rem">
            <p>The WhatsApp server is not running yet. Add one cron job in <strong>hPanel → Advanced → Cron Jobs</strong>, every minute (* * * * *), with this command:</p>
            <code style="display:block;word-break:break-all;font-size:.8rem">{{ \App\Services\Outreach\WhatsappRunner::cronCommand() }}</code>
        </div>
    @elseif($state === 'error')
        <p style="font-size:.9rem;border-radius:10px;padding:.8rem 1rem;background:rgb(239 68 68 / .1);text-align:left">{{ $device->link_error ?: 'The WhatsApp server reported a problem.' }} It tries again by itself.</p>
    @else
        <x-filament::loading-indicator style="width:2rem;height:2rem" />
        <p style="font-size:.9rem;opacity:.8">
            @if($state === 'stopped')
                The WhatsApp server is starting again. This takes up to a minute.
            @else
                Getting a QR code from WhatsApp. This takes up to a minute the first time.
            @endif
        </p>
    @endif
</div>
