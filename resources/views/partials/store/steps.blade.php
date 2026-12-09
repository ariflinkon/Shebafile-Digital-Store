{{-- Checkout progress: cart → details & payment → payment check → download. Expects $step (1–4). --}}
@php($pos = ($step - 0.5) / 4 * 100)
<div class="cstep" aria-label="{{ __('store.steps')[$step - 1] }}">
    @foreach (__('store.steps') as $i => $label)
        <span @class(['on' => $i + 1 === $step, 'done' => $i + 1 < $step])>{{ $label }}</span>
    @endforeach
    <div class="track" aria-hidden="true"><i class="fill" style="width:{{ $pos }}%"></i><span class="knob" style="left:{{ $pos }}%"></span></div>
</div>
