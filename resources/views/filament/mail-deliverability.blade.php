<div class="sf-dns">
    <style>
        .sf-dns{display:flex;flex-direction:column;gap:.75rem;font-size:.875rem;line-height:1.5;color:var(--gray-700)}
        .dark .sf-dns{color:var(--gray-300)}
        .sf-dns-row{display:grid;grid-template-columns:7.5rem 1fr;gap:.25rem 1rem;padding:.75rem 0;border-top:1px solid var(--gray-100)}
        .dark .sf-dns-row{border-color:rgb(255 255 255/.06)}
        .sf-dns-row:first-of-type{border-top:0;padding-top:0}
        .sf-dns-name{font-weight:600;color:var(--gray-950);display:flex;flex-direction:column;gap:.25rem}
        .dark .sf-dns-name{color:#fff}
        .sf-dns-pill{align-self:flex-start;font-size:.75rem;font-weight:600;padding:.05rem .5rem;border-radius:999px}
        .sf-dns-pill.ok{background:var(--success-50);color:var(--success-700)}
        .sf-dns-pill.warn{background:var(--warning-50);color:var(--warning-700)}
        .sf-dns-pill.bad{background:var(--danger-50);color:var(--danger-700)}
        .dark .sf-dns-pill.ok{background:rgb(34 197 94/.12);color:var(--success-400)}
        .dark .sf-dns-pill.warn{background:rgb(245 158 11/.12);color:var(--warning-400)}
        .dark .sf-dns-pill.bad{background:rgb(239 68 68/.12);color:var(--danger-400)}
        .sf-dns-note{color:var(--gray-500)}
        .sf-dns code{font-size:.8rem;word-break:break-all;background:var(--gray-50);padding:.1rem .35rem;border-radius:.35rem}
        .dark .sf-dns code{background:rgb(255 255 255/.06)}
        .sf-dns-add{margin-top:.35rem;display:grid;grid-template-columns:auto 1fr;gap:.2rem .75rem}
        .sf-dns-add dt{color:var(--gray-500)}
        .sf-dns-add dd{margin:0}
        @media (max-width:640px){.sf-dns-row{grid-template-columns:1fr}}
    </style>

    @if (! $rows)
        <p class="sf-dns-note">Set the mailbox above and save; the check runs for its domain.</p>
    @else
        <p class="sf-dns-note">Domain checked: <strong>{{ $domain }}</strong></p>
        @foreach ($rows as $r)
            @php($state = $r['ok'] ? ($r['warn'] ? 'warn' : 'ok') : ($r['warn'] ? 'warn' : 'bad'))
            <div class="sf-dns-row">
                <div class="sf-dns-name">
                    {{ $r['label'] }}
                    <span class="sf-dns-pill {{ $state }}">{{ ['ok' => 'OK', 'warn' => 'Check', 'bad' => 'Missing'][$state] }}</span>
                </div>
                <div>
                    <div class="sf-dns-note">{{ $r['note'] }}</div>
                    @if ($r['found'])
                        <div>Found: <code>{{ $r['found'] }}</code></div>
                    @endif
                    @if ($r['add'])
                        <dl class="sf-dns-add">
                            <dt>Add</dt><dd><strong>{{ $r['add'][0] }}</strong> record</dd>
                            <dt>Name</dt><dd><code>{{ $r['add'][1] }}</code></dd>
                            <dt>Value</dt><dd><code>{{ $r['add'][2] }}</code></dd>
                        </dl>
                    @endif
                </div>
            </div>
        @endforeach
    @endif
</div>
