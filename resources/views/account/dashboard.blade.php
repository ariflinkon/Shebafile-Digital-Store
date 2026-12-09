@extends('layouts.app')

@section('title', __('account.dashboard.title'))

@section('content')
    <div class="card wide">
        <h1>{{ __('account.dashboard.welcome', ['name' => $user->name]) }}</h1>
        <div class="grid">
            @foreach (['orders', 'downloads', 'licenses'] as $section)
                <a class="tile" href="{{ route('account.'.$section) }}"><strong>{{ __('account.dashboard.'.$section) }}</strong></a>
            @endforeach
            @foreach (['courses', 'invoices', 'wishlist'] as $section)
                <div class="tile"><strong>{{ __('account.dashboard.'.$section) }}</strong><div class="muted">{{ __('account.dashboard.coming_soon') }}</div></div>
            @endforeach
            <a class="tile" href="{{ route('account.profile') }}"><strong>{{ __('account.dashboard.profile') }}</strong></a>
        </div>
    </div>
@endsection
