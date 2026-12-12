{{-- Locked details of a paid tool: blurred sample rows (no real data) with the buy options on top. --}}
<div class="tlock">
    <div class="tlock-bg" aria-hidden="true">
        <table class="ttab"><tbody>
            @foreach (range(1, 6) as $i)<tr><td>████████ ███</td><td>██ %</td><td>৳ ██,███</td></tr>@endforeach
        </tbody></table>
    </div>
    <div class="tlock-card">
        <span class="tlock-ic"><x-ico n="lock"/></span>
        <h3>{{ __('tools.locked_title') }}</h3>
        <p>{{ __('tools.locked_text') }}</p>
        @include('tools.buy')
    </div>
</div>
