<x-filament-panels::page>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:end">
        <label class="text-sm">{{ __('From') }}<br>
            <input type="date" wire:model.live="from" class="fi-input" style="border:1px solid rgb(0 0 0 / .15);border-radius:6px;padding:6px 8px"></label>
        <label class="text-sm">{{ __('To') }}<br>
            <input type="date" wire:model.live="to" class="fi-input" style="border:1px solid rgb(0 0 0 / .15);border-radius:6px;padding:6px 8px"></label>
        @foreach (['today' => __('Today'), '7' => __('7 days'), '30' => __('30 days'), 'month' => __('This month'), 'last_month' => __('Last month'), 'year' => __('This year')] as $key => $label)
            <x-filament::button size="sm" color="gray" wire:click="preset('{{ $key }}')">{{ $label }}</x-filament::button>
        @endforeach
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px">
        @foreach ([
            __('Revenue') => money($summary['revenue'], 'BDT', false),
            __('Orders') => number_format($summary['orders']),
            __('Average order') => money($summary['average'], 'BDT', false),
            __('Items sold') => number_format($summary['items']),
            __('Discounts given') => money($summary['discounts'], 'BDT', false),
            __('New customers') => number_format($summary['new_customers']),
            __('Refunded') => money($summary['refunded'], 'BDT', false).' ('.$summary['refunds'].')',
        ] as $label => $value)
            <x-filament::section compact>
                <div class="text-sm text-gray-500">{{ $label }}</div>
                <div style="font-size:1.35rem;font-weight:600">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
        <x-filament::section :heading="__('Best sellers')">
            <table style="width:100%;font-size:14px">
                @forelse ($products as $p)
                    <tr style="border-bottom:1px solid rgb(0 0 0 / .06)"><td style="padding:5px 0">{{ $p['name'] }}</td>
                        <td style="text-align:end">{{ $p['quantity'] }}</td><td style="text-align:end;white-space:nowrap">{{ money($p['revenue'], 'BDT', false) }}</td></tr>
                @empty
                    <tr><td class="text-gray-500">{{ __('No sales in this period.') }}</td></tr>
                @endforelse
            </table>
        </x-filament::section>
        <x-filament::section :heading="__('Where buyers came from')">
            <table style="width:100%;font-size:14px">
                @foreach ($sources as $s)
                    <tr style="border-bottom:1px solid rgb(0 0 0 / .06)"><td style="padding:5px 0">{{ $s['source'] }}</td>
                        <td style="text-align:end">{{ $s['orders'] }}</td><td style="text-align:end;white-space:nowrap">{{ money($s['revenue'], 'BDT', false) }}</td></tr>
                @endforeach
            </table>
        </x-filament::section>
        <x-filament::section :heading="__('Payment methods')">
            <table style="width:100%;font-size:14px">
                @foreach ($methods as $m)
                    <tr style="border-bottom:1px solid rgb(0 0 0 / .06)"><td style="padding:5px 0">{{ $m['method'] }}</td>
                        <td style="text-align:end">{{ $m['orders'] }}</td><td style="text-align:end;white-space:nowrap">{{ money($m['revenue'], 'BDT', false) }}</td></tr>
                @endforeach
            </table>
        </x-filament::section>
    </div>

    <x-filament::section :heading="__('By day')" collapsible>
        <table style="width:100%;font-size:14px">
            <tr class="text-gray-500"><th style="text-align:start">{{ __('Date') }}</th><th style="text-align:end">{{ __('Orders') }}</th><th style="text-align:end">{{ __('Revenue') }}</th></tr>
            @foreach ($daily as $day => $row)
                <tr style="border-bottom:1px solid rgb(0 0 0 / .06)"><td style="padding:4px 0">{{ \Carbon\Carbon::parse($day)->format('d M Y, D') }}</td>
                    <td style="text-align:end">{{ $row['orders'] }}</td><td style="text-align:end">{{ money($row['revenue'], 'BDT', false) }}</td></tr>
            @endforeach
        </table>
    </x-filament::section>
</x-filament-panels::page>
