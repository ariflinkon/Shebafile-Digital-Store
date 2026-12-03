@extends('layouts.app')

@section('title', __('account.verify.action'))

@section('content')
    <div class="card">
        <h1>{{ __('account.verify.action') }}</h1>
        <p>{{ __('account.verify.notice') }}</p>
        <form method="post" action="{{ route('verification.send') }}">
            @csrf
            <button class="btn" type="submit">{{ __('account.verify.action') }}</button>
        </form>
    </div>
@endsection
