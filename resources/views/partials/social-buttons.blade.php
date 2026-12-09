@if (! empty($socialProviders))
    <p class="muted" style="text-align:center;margin:16px 0 0">{{ __('account.login.or') }}</p>
    @foreach ($socialProviders as $provider)
        <a class="btn outline" href="{{ route('social.redirect', $provider) }}">{{ __('account.login.with_'.$provider) }}</a>
    @endforeach
@endif
