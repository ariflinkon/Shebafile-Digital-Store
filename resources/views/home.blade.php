@extends('layouts.app')

@section('content')
    <div class="card wide">
        <h1>{{ t(setting('general.site_name')) }}</h1>
        <p>{{ t(setting('general.tagline')) }}</p>
        <p class="muted">
            {{ is_bn() ? 'স্টোরফ্রন্টের ডিজাইন শিগগিরই আসছে।' : 'The storefront design is coming soon.' }}
            {{ is_bn() ? 'উদাহরণ দাম:' : 'Sample price:' }} <strong>{{ money(1250) }}</strong>
        </p>
    </div>
@endsection
