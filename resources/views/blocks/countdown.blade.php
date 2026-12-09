{{-- Page-builder block. Gets $block (data, already in the visitor's language), $id (anchor) and $context (product or null). --}}
<section id="{{ $id }}" class="blk blk-cd" data-countdown-wrap>
    <div class="wrap">
        <div class="cdbox">
            <div>
                @if (! empty($block['heading']))<h2>{{ $block['heading'] }}</h2>@endif
                @if (! empty($block['text']))<p>{{ $block['text'] }}</p>@endif
            </div>
            <div class="cd" data-countdown="{{ $block['ends_at_iso'] ?? '' }}" @if (($block['mode'] ?? 'fixed') === 'evergreen') data-evergreen="{{ (int) $block['hours'] }}" data-cd-key="sf-cd:{{ trim(request()->path(), '/') }}:{{ $id }}" @endif data-bn="{{ app()->getLocale() === 'bn' ? 1 : 0 }}">
                <span data-cd="d">00<small>{{ __('store.product.cd_days') }}</small></span>
                <span data-cd="h">00<small>{{ __('store.product.cd_hours') }}</small></span>
                <span data-cd="m">00<small>{{ __('store.product.cd_minutes') }}</small></span>
                <span data-cd="s">00<small>{{ __('store.product.cd_seconds') }}</small></span>
            </div>
        </div>
    </div>
</section>
