<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:end">
    <label class="text-sm">{{ __('From') }}<br>
        <input type="date" wire:model.live="from" class="fi-input" style="border:1px solid rgb(0 0 0 / .15);border-radius:6px;padding:6px 8px"></label>
    <label class="text-sm">{{ __('To') }}<br>
        <input type="date" wire:model.live="to" class="fi-input" style="border:1px solid rgb(0 0 0 / .15);border-radius:6px;padding:6px 8px"></label>
    @foreach (['today' => __('Today'), '7' => __('7 days'), '30' => __('30 days'), 'month' => __('This month'), 'last_month' => __('Last month'), 'year' => __('This year')] as $key => $label)
        <x-filament::button size="sm" color="gray" wire:click="preset('{{ $key }}')">{{ $label }}</x-filament::button>
    @endforeach
</div>
