{{-- Google / Facebook sign-in. Expects $socialProviders (list of enabled provider keys). --}}
@if (! empty($socialProviders))
    <div class="soc2">
        @foreach ($socialProviders as $provider)
            <a href="{{ route('social.redirect', $provider) }}">
                @if ($provider === 'google')
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M22.6 12.2c0-.8-.1-1.5-.2-2.2H12v4.2h5.9a5 5 0 0 1-2.2 3.3v2.7h3.6c2.1-1.9 3.3-4.8 3.3-8Z"/><path fill="#34A853" d="M12 23c3 0 5.5-1 7.3-2.7l-3.6-2.7c-1 .7-2.2 1-3.7 1-2.9 0-5.3-1.9-6.2-4.5H2.1v2.8A11 11 0 0 0 12 23Z"/><path fill="#FBBC05" d="M5.8 14.1a6.6 6.6 0 0 1 0-4.2V7.1H2.1a11 11 0 0 0 0 9.8Z"/><path fill="#EA4335" d="M12 5.4c1.6 0 3.1.6 4.2 1.6l3.2-3.2A11 11 0 0 0 2.1 7.1l3.7 2.8C6.7 7.3 9.1 5.4 12 5.4Z"/></svg>
                @elseif ($provider === 'facebook')
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="#1877F2"/><path fill="#fff" d="M13.4 23v-8.2h2.8l.4-3.2h-3.2V9.6c0-.9.3-1.6 1.6-1.6h1.7V5.2a23 23 0 0 0-2.5-.1c-2.5 0-4.2 1.5-4.2 4.3v2.3H7.2v3.2H10V23Z"/></svg>
                @endif
                {{ __('account.login.with_'.$provider) }}
            </a>
        @endforeach
    </div>
    <div class="or">{{ __('store.auth.or_email') }}</div>
@endif
