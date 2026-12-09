{{-- Enrolled courses (Learn\CourseController::index): $courses [product, progress{done,total,percent}, certificate]. --}}
@extends('layouts.account')
@use('App\Support\Storefront')
@section('title', __('account.dashboard.courses'))
@section('acc_title', __('store.acc.courses'))
@section('acc_key', 'courses')

@section('acc_body')
    @forelse ($courses as $course)
        @php($p = $course['product'])
        <div class="cont">
            @include('partials.store.thumb', ['src' => Storefront::image($p, 480), 'type' => $p->type, 'w' => 180])
            <div>
                <b class="ct">{{ t($p->name) }}</b>
                <div class="bar" role="progressbar" aria-valuenow="{{ $course['progress']['percent'] }}" aria-valuemin="0" aria-valuemax="100"><i style="width:{{ $course['progress']['percent'] }}%"></i></div>
                <small class="muted">{{ __('learn.progress', ['done' => bn_digits($course['progress']['done']), 'total' => bn_digits($course['progress']['total']), 'percent' => bn_digits($course['progress']['percent'])]) }}</small>
                @if ($course['certificate'])
                    <div><a class="lk small" href="{{ route('certificate.show', $course['certificate']) }}"><x-ico n="cert"/> {{ __('learn.view_certificate') }}</a></div>
                @endif
            </div>
            <a class="btn" href="{{ route('learn.start', $p->slug) }}"><x-ico n="play"/>{{ $course['progress']['done'] ? __('learn.continue') : __('learn.start') }}</a>
        </div>
    @empty
        <div class="empty"><x-ico n="course" class="two"/><p>{{ __('learn.no_courses') }}</p><a class="btn sm" href="{{ route('shop', ['type' => 'course']) }}">{{ __('store.type_filters.course') }}</a></div>
    @endforelse
@endsection
