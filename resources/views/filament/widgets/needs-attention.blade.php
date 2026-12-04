<x-filament-widgets::widget>
    <x-filament::section :heading="__('Needs attention')" compact>
        @if ($items === [])
            <p class="text-sm text-gray-500" style="display:flex;gap:6px;align-items:center">
                <x-filament::icon icon="heroicon-o-check-circle" class="h-5 w-5 text-success-600" /> {{ __('All caught up. Nothing is waiting for you.') }}
            </p>
        @else
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px">
                @foreach ($items as $item)
                    <a href="{{ $item['url'] }}" style="display:flex;gap:10px;align-items:center;padding:8px 10px;border:1px solid rgb(0 0 0 / .08);border-radius:6px">
                        <x-filament::icon :icon="$item['icon']" @class(['h-5 w-5', 'text-danger-600' => $item['color'] === 'danger', 'text-warning-600' => $item['color'] === 'warning', 'text-info-600' => $item['color'] === 'info', 'text-gray-500' => $item['color'] === 'gray']) />
                        <span style="flex:1" class="text-sm">{{ $item['label'] }}</span>
                        <x-filament::badge :color="$item['color']">{{ number_format($item['count']) }}</x-filament::badge>
                    </a>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
