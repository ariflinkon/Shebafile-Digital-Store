<x-filament-widgets::widget>
    <x-filament::section :heading="__('E-mail providers')" compact>
        <x-slot name="afterHeader">
            <x-filament::link :href="$url" size="sm">{{ __('Settings') }}</x-filament::link>
        </x-slot>
        @include('filament.mail-provider-usage', ['providers' => $providers])
    </x-filament::section>
</x-filament-widgets::widget>
