{{-- Printable certificate. Functional placeholder; the storefront design replaces the markup. --}}
@extends('layouts.app')
@section('title', __('learn.certificate_title').' · '.$certificate->student_name)
@push('head')<style>@media print { header, footer, nav, .no-print { display: none !important } body { background: #fff } .card { box-shadow: none } }</style>@endpush
@section('content')
<div class="card wide" style="text-align:center;padding:48px 32px;border:6px double var(--sf-violet)">
    @if (session('status'))<div class="alert ok no-print">{{ session('status') }}</div>@endif
    <p class="muted" style="letter-spacing:.2em;text-transform:uppercase">{{ t(setting('general.site_name')) }}</p>
    <h1 style="margin:8px 0 24px">{{ __('learn.certificate_title') }}</h1>
    <p>{{ __('learn.certificate_line') }}</p>
    <p style="font-size:28px;font-weight:700;margin:8px 0">{{ $certificate->student_name }}</p>
    <p>{{ __('learn.certificate_completed') }}</p>
    <p style="font-size:22px;font-weight:600;margin:8px 0 24px">{{ t($certificate->course_name) }}</p>
    <p class="muted">{{ $certificate->issued_at->translatedFormat('j F Y') }} · {{ __('learn.certificate_code') }}: {{ $certificate->code }}</p>
    <p class="muted" style="font-size:12px">{{ __('learn.certificate_verify', ['url' => route('certificate.show', $certificate)]) }}</p>
    <button class="btn no-print" style="width:auto" onclick="window.print()">{{ __('learn.print') }}</button>
</div>
@endsection
