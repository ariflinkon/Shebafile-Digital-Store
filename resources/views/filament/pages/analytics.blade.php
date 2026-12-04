@php
    $pct = fn ($v) => $v === null ? '–' : $v.'%';
    $row = 'border-bottom:1px solid rgb(0 0 0 / .06)';
@endphp
<x-filament-panels::page>
    @include('filament.pages.partials.date-range')

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px">
        @foreach ([
            [__('Product views'), number_format($funnel['views']), null],
            [__('Added to cart'), number_format($funnel['carts']), __(':rate of views', ['rate' => $pct($funnel['cart_rate'])])],
            [__('Orders placed'), number_format($funnel['placed']), null],
            [__('Paid orders'), number_format($funnel['paid']), __(':rate paid', ['rate' => $pct($funnel['payment_rate'])])],
            [__('Conversion'), $pct($funnel['conversion']), __('paid orders ÷ product views')],
        ] as [$label, $value, $hint])
            <x-filament::section compact>
                <div class="text-sm text-gray-500">{{ $label }}</div>
                <div style="font-size:1.35rem;font-weight:600">{{ $value }}</div>
                @if ($hint)<div class="text-xs text-gray-500">{{ $hint }}</div>@endif
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section :heading="__('Products')" :description="__('Views and add-to-carts are counted from the store pages (not bots, not staff).')">
        <div style="overflow-x:auto">
            <table style="width:100%;font-size:14px;min-width:640px">
                <tr class="text-gray-500">
                    <th style="text-align:start">{{ __('Product') }}</th>
                    @foreach (['views' => __('Views'), 'carts' => __('Added to cart'), 'orders' => __('Orders'), 'revenue' => __('Revenue'), 'conversion' => __('Conversion')] as $key => $label)
                        <th style="text-align:end"><button type="button" wire:click="sortBy('{{ $key }}')" style="{{ $sort === $key ? 'font-weight:700;text-decoration:underline' : '' }}">{{ $label }}</button></th>
                    @endforeach
                </tr>
                @forelse ($products as $p)
                    <tr style="{{ $row }}">
                        <td style="padding:5px 0">{{ $p['name'] }}</td>
                        <td style="text-align:end">{{ number_format($p['views']) }}</td>
                        <td style="text-align:end">{{ number_format($p['carts']) }}</td>
                        <td style="text-align:end">{{ number_format($p['orders']) }}</td>
                        <td style="text-align:end;white-space:nowrap">{{ money($p['revenue'], 'BDT', false) }}</td>
                        <td style="text-align:end">{{ $pct($p['conversion']) }}</td>
                    </tr>
                @empty
                    <tr><td class="text-gray-500">{{ __('No views or sales in this period.') }}</td></tr>
                @endforelse
            </table>
        </div>
    </x-filament::section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
        <x-filament::section :heading="__('New and returning buyers')">
            <table style="width:100%;font-size:14px">
                <tr style="{{ $row }}"><td style="padding:5px 0">{{ __('New buyers') }}</td><td style="text-align:end">{{ number_format($customers['new']) }}</td><td style="text-align:end">{{ money($customers['new_revenue'], 'BDT', false) }}</td></tr>
                <tr style="{{ $row }}"><td style="padding:5px 0">{{ __('Returning buyers') }}</td><td style="text-align:end">{{ number_format($customers['returning']) }}</td><td style="text-align:end">{{ money($customers['returning_revenue'], 'BDT', false) }}</td></tr>
                <tr style="{{ $row }}"><td style="padding:5px 0">{{ __('Bought more than once (all time)') }}</td><td></td><td style="text-align:end">{{ $pct($customers['repeat_rate']) }}</td></tr>
                <tr><td style="padding:5px 0">{{ __('Average spend per buyer (all time)') }}</td><td></td><td style="text-align:end">{{ money($customers['lifetime_value'], 'BDT', false) }}</td></tr>
            </table>
        </x-filament::section>
        <x-filament::section :heading="__('Viewed but not bought')" :description="__('Worth a better description, price or offer.')">
            <table style="width:100%;font-size:14px">
                @forelse ($notBought as $p)
                    <tr style="{{ $row }}"><td style="padding:5px 0">{{ $p['name'] }}</td><td style="text-align:end">{{ number_format($p['views']) }} {{ __('views') }}</td><td style="text-align:end">{{ number_format($p['carts']) }} {{ __('carts') }}</td></tr>
                @empty
                    <tr><td class="text-gray-500">{{ __('Nothing here.') }}</td></tr>
                @endforelse
            </table>
        </x-filament::section>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
        <x-filament::section :heading="__('Best customers')">
            <table style="width:100%;font-size:14px">
                @forelse ($topCustomers as $c)
                    <tr style="{{ $row }}">
                        <td style="padding:5px 0">
                            @if ($c['user_id'])<a href="{{ \App\Filament\Resources\Users\UserResource::getUrl('edit', ['record' => $c['user_id']]) }}" class="text-primary-600">{{ $c['name'] ?: $c['email'] }}</a>@else{{ $c['name'] ?: $c['email'] }}@endif
                            <div class="text-xs text-gray-500">{{ $c['email'] }}</div>
                        </td>
                        <td style="text-align:end">{{ $c['orders'] }}</td>
                        <td style="text-align:end;white-space:nowrap">{{ money($c['revenue'], 'BDT', false) }}</td>
                    </tr>
                @empty
                    <tr><td class="text-gray-500">{{ __('No sales in this period.') }}</td></tr>
                @endforelse
            </table>
        </x-filament::section>
        <x-filament::section :heading="__('Coupons')">
            <table style="width:100%;font-size:14px">
                <tr class="text-gray-500"><th style="text-align:start">{{ __('Code') }}</th><th style="text-align:end">{{ __('Uses') }}</th><th style="text-align:end">{{ __('Discount') }}</th><th style="text-align:end">{{ __('Sales') }}</th></tr>
                @forelse ($coupons as $c)
                    <tr style="{{ $row }}"><td style="padding:5px 0">{{ strtoupper($c['code']) }}</td><td style="text-align:end">{{ $c['uses'] }}</td>
                        <td style="text-align:end;white-space:nowrap">{{ money($c['discount'], 'BDT', false) }}</td><td style="text-align:end;white-space:nowrap">{{ money($c['revenue'], 'BDT', false) }}</td></tr>
                @empty
                    <tr><td class="text-gray-500" colspan="4">{{ __('No coupons used in this period.') }}</td></tr>
                @endforelse
            </table>
        </x-filament::section>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
        <x-filament::section :heading="__('Devices')">
            <table style="width:100%;font-size:14px">
                @foreach ($devices as $d)
                    <tr style="{{ $row }}"><td style="padding:5px 0">{{ __(ucfirst($d['device'])) }}</td><td style="text-align:end">{{ $d['orders'] }}</td><td style="text-align:end;white-space:nowrap">{{ money($d['revenue'], 'BDT', false) }}</td></tr>
                @endforeach
            </table>
        </x-filament::section>
        <x-filament::section :heading="__('Countries')">
            <table style="width:100%;font-size:14px">
                @foreach ($countries as $c)
                    <tr style="{{ $row }}"><td style="padding:5px 0">{{ (class_exists(\Locale::class) ? \Locale::getDisplayRegion('-'.$c['country'], app()->getLocale()) : '') ?: $c['country'] }}</td><td style="text-align:end">{{ $c['orders'] }}</td><td style="text-align:end;white-space:nowrap">{{ money($c['revenue'], 'BDT', false) }}</td></tr>
                @endforeach
            </table>
        </x-filament::section>
    </div>
</x-filament-panels::page>
