@extends('layouts.app')

@section('title', __('account.maintenance'))

@section('content')
    <div class="card"><h1>{{ __('account.maintenance') }}</h1><p>{{ t(setting('general.maintenance_message')) }}</p></div>
@endsection
