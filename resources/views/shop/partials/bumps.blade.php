{{-- Order bumps ("linked products") on the product-page order form: thumbnail first, then the title. --}}
@foreach ($bumps as $bump)
    @php($bp = (float) ($bump->pivot->special_price ?? $bump->price()))
    <label class="bump">
        <input type="checkbox" name="bumps[]" value="{{ $bump->id }}" data-bump-price="{{ $bp }}" @checked(in_array($bump->id, old('bumps', [])))>
        @include('partials.store.thumb', ['src' => \App\Support\Storefront::image($bump, 160), 'type' => $bump->type, 'w' => 64])
        <span class="bumpt">
            <b>{{ t($bump->name) }}</b>
            <span>{{ __('store.product.bump_title', ['price' => money($bp)]) }}</span>
            @if ($bp < $bump->price())<small>{{ __('store.product.bump_note', ['price' => money($bump->price())]) }}</small>@endif
        </span>
    </label>
@endforeach
