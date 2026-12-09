<x-filament-widgets::widget>
    <x-filament::section :heading="__('Best sellers, 30 days')">
        @forelse ($products as $p)
            <div style="display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-bottom:1px solid rgb(0 0 0 / .06)">
                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $p['name'] }}</span>
                <span style="white-space:nowrap" class="text-gray-500">{{ $p['quantity'] }} · {{ money($p['revenue'], 'BDT', false) }}</span>
            </div>
        @empty
            <p class="text-gray-500 text-sm">{{ __('No sales yet.') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
