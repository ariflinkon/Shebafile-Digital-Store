{{-- Printable certificate (public, verifiable by its URL). --}}
@extends('layouts.app')
@section('title', __('learn.certificate_title').' · '.$certificate->student_name)
@push('head')<style>@media print{.hdr,.ft,.no-print,#sf-consent{display:none!important}body{background:#fff}.certband{padding:0}.cert{box-shadow:none;margin:0}}</style>@endpush

@section('content')
<section class="band certband">
    <div class="wrap">
        @if (session('status'))<div class="alert ok no-print">{{ session('status') }}</div>@endif
        <div class="cert">
            <img class="clogo" src="/brand/shebafile-logo-white.webp" width="653" height="177" alt="ShebaFile">
            <p class="ckick">{{ __('learn.certificate_title') }}</p>
            <p>{{ __('learn.certificate_line') }}</p>
            <p class="cname">{{ $certificate->student_name }}</p>
            <p>{{ __('learn.certificate_completed') }}</p>
            <p class="ccourse">{{ t($certificate->course_name) }}</p>
            <div class="cfoot">
                <span>{{ bn_digits($certificate->issued_at->translatedFormat('j F Y')) }}</span>
                <span>{{ __('learn.certificate_code') }}: <b>{{ $certificate->code }}</b></span>
            </div>
            <p class="cverify">{{ __('learn.certificate_verify', ['url' => route('certificate.show', $certificate)]) }}</p>
        </div>
        <p class="c no-print mt-s"><button class="btn" type="button" data-print><x-ico n="dl"/>{{ __('learn.print') }}</button></p>
    </div>
</section>
@endsection
