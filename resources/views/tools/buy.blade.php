{{-- Buy options for a paid tool: one-time unlock and 1/3/6-month plans (paid once through EPS). Needs $tool, $unlockLabel. --}}
@if ($tool->isForSale())
    @auth('web')
        <form method="post" action="{{ route('tools.buy', $tool) }}" class="tbuy">
            @csrf
            <fieldset class="tiers">
                <legend>{{ __('tools.choose') }}</legend>
                @if ((float) $tool->unlock_price > 0)
                    <label class="tier"><input type="radio" name="option" value="unlock" checked>
                        <span class="tn"><b>{{ __('tools.one_time') }}</b><small>{{ $unlockLabel }}</small></span>
                        <span class="tp"><b>{{ money($tool->unlock_price) }}</b></span></label>
                @endif
                @foreach ($tool->salePlans() as $plan)
                    <label class="tier"><input type="radio" name="option" value="plan:{{ $plan->id }}" @checked(! ((float) $tool->unlock_price > 0) && $loop->first)>
                        <span class="tn"><b>{{ trans_choice('tools.months', $plan->months, ['n' => bn_digits($plan->months)]) }}</b><small>{{ __('tools.plan_note') }}</small></span>
                        <span class="tp"><b>{{ money($plan->price) }}</b></span></label>
                @endforeach
            </fieldset>
            <button class="btn" type="submit"><x-ico n="unlock"/>{{ __('tools.buy') }}</button>
            <p class="tnote"><x-ico n="shield"/>{{ __('tools.pay_note') }}</p>
        </form>
    @else
        <a class="btn" href="{{ route('login') }}"><x-ico n="user"/>{{ __('tools.login_to_buy') }}</a>
    @endauth
@else
    <p class="mute">{{ __('tools.not_for_sale') }}</p>
@endif
