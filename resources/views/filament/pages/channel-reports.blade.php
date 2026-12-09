@php
    $pct = fn ($v) => $v === null ? '–' : $v.'%';
    $row = 'border-bottom:1px solid rgb(0 0 0 / .06)';
    $names = ['' => __('All channels'), 'email' => __('E-mail'), 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];
    $seenHint = match ($channel) {
        'sms' => __('SMS has no read receipts: only link clicks show.'),
        'whatsapp' => __('Blue ticks; people who turned off read receipts never show as seen.'),
        'email' => __('Images loaded or a link clicked. Some mail apps block images.'),
        default => null,
    };
    $max = max(1, collect($daily)->max('sent'));
@endphp
<x-filament-panels::page>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
        <x-filament::tabs>
            @foreach ($names as $key => $label)
                <x-filament::tabs.item :active="$channel === $key" wire:click="pick('{{ $key }}')">{{ $label }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
        @include('filament.pages.partials.date-range')
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px">
        @foreach ([
            [__('Sent'), number_format($totals['sent']), __(':n waiting, :s skipped', ['n' => number_format($totals['queued']), 's' => number_format($totals['skipped'])])],
            [__('Delivered'), number_format($totals['delivered']), $pct($totals['delivery_rate']).' '.__('of sent')],
            [__('Seen'), number_format($totals['seen']), $pct($totals['seen_rate']).' '.__('of sent')],
            [__('Clicked'), number_format($totals['clicked']), __(':rate of sent · :n clicks', ['rate' => $pct($totals['click_rate']), 'n' => number_format($totals['clicks'])])],
            [__('Failed'), number_format($totals['failed']), null],
            [__('Orders from messages'), number_format($totals['orders']), money($totals['revenue'], 'BDT', false)],
        ] as [$label, $value, $hint])
            <x-filament::section compact>
                <div class="text-sm text-gray-500">{{ $label }}</div>
                <div style="font-size:1.35rem;font-weight:600">{{ $value }}</div>
                @if ($hint)<div class="text-xs text-gray-500">{{ $hint }}</div>@endif
            </x-filament::section>
        @endforeach
    </div>
    @if ($seenHint)<p class="text-xs text-gray-500">{{ $seenHint }}</p>@endif

    @if ($byChannel)
        <x-filament::section :heading="__('Channels side by side')">
            <div style="overflow-x:auto">
                <table style="width:100%;font-size:14px;min-width:640px">
                    <tr class="text-gray-500">
                        <th style="text-align:start">{{ __('Channel') }}</th>
                        @foreach ([__('Sent'), __('Delivered'), __('Seen'), __('Clicked'), __('Failed'), __('Orders'), __('Revenue')] as $h)<th style="text-align:end">{{ $h }}</th>@endforeach
                    </tr>
                    @foreach ($byChannel as $key => $t)
                        <tr style="{{ $row }}">
                            <td style="padding:6px 0"><button type="button" wire:click="pick('{{ $key }}')" style="font-weight:600">{{ $names[$key] }}</button></td>
                            <td style="text-align:end">{{ number_format($t['sent']) }}</td>
                            <td style="text-align:end">{{ number_format($t['delivered']) }} <span class="text-xs text-gray-500">{{ $pct($t['delivery_rate']) }}</span></td>
                            <td style="text-align:end">{{ number_format($t['seen']) }} <span class="text-xs text-gray-500">{{ $pct($t['seen_rate']) }}</span></td>
                            <td style="text-align:end">{{ number_format($t['clicked']) }} <span class="text-xs text-gray-500">{{ $pct($t['click_rate']) }}</span></td>
                            <td style="text-align:end">{{ number_format($t['failed']) }}</td>
                            <td style="text-align:end">{{ number_format($t['orders']) }}</td>
                            <td style="text-align:end;white-space:nowrap">{{ money($t['revenue'], 'BDT', false) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section :heading="__('Day by day')" :description="__('Bar = sent; the darker part was seen.')">
        <div style="display:flex;align-items:flex-end;gap:2px;height:140px;overflow-x:auto">
            @foreach ($daily as $d)
                <div title="{{ $d['day'] }}: {{ __('sent') }} {{ $d['sent'] }}, {{ __('delivered') }} {{ $d['delivered'] }}, {{ __('seen') }} {{ $d['seen'] }}, {{ __('clicked') }} {{ $d['clicked'] }}, {{ __('failed') }} {{ $d['failed'] }}"
                     style="flex:1;min-width:6px;display:flex;flex-direction:column;justify-content:flex-end;height:100%">
                    <div style="height:{{ round(($d['sent'] - $d['seen']) / $max * 100) }}%;background:rgb(119 16 149 / .3);border-radius:2px 2px 0 0"></div>
                    <div style="height:{{ round($d['seen'] / $max * 100) }}%;background:#771095"></div>
                </div>
            @endforeach
        </div>
        <div class="text-xs text-gray-500" style="display:flex;justify-content:space-between;margin-top:4px">
            <span>{{ $daily[0]['day'] ?? '' }}</span><span>{{ end($daily)['day'] ?? '' }}</span>
        </div>
    </x-filament::section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        <x-filament::section :heading="__('By campaign and automation')">
            <div style="overflow-x:auto">
                <table style="width:100%;font-size:14px">
                    <tr class="text-gray-500"><th style="text-align:start">{{ __('Name') }}</th><th style="text-align:end">{{ __('Sent') }}</th><th style="text-align:end">{{ __('Seen') }}</th><th style="text-align:end">{{ __('Clicked') }}</th><th style="text-align:end">{{ __('Failed') }}</th></tr>
                    @forelse ($sources as $s)
                        <tr style="{{ $row }}">
                            <td style="padding:5px 0">{{ $s['name'] }} <span class="text-xs text-gray-500">· {{ $names[$s['channel']] ?? $s['channel'] }} · {{ __($s['kind']) }}</span></td>
                            <td style="text-align:end">{{ number_format($s['sent']) }}</td>
                            <td style="text-align:end">{{ number_format($s['seen']) }}</td>
                            <td style="text-align:end">{{ number_format($s['clicked']) }}</td>
                            <td style="text-align:end">{{ number_format($s['failed']) }}</td>
                        </tr>
                    @empty
                        <tr><td class="text-gray-500">{{ __('No messages in this period.') }}</td></tr>
                    @endforelse
                </table>
            </div>
        </x-filament::section>
        <x-filament::section :heading="__('Why messages failed')">
            <table style="width:100%;font-size:14px">
                @forelse ($failures as $f)
                    <tr style="{{ $row }}"><td style="padding:5px 0">{{ \Illuminate\Support\Str::limit($f['reason'], 90) }}</td><td style="text-align:end">{{ number_format($f['total']) }}</td></tr>
                @empty
                    <tr><td class="text-gray-500">{{ __('No failures.') }}</td></tr>
                @endforelse
            </table>
        </x-filament::section>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
