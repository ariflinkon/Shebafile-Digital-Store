@extends('layouts.app')

@section('title', __('store.home.title'))

{{-- Home page (HomeController): $sections in the order set in Admin → Content → Home page.
     Built-in sections (home_*) use home/*.blade.php; the rest are the page-builder blocks. --}}
@section('content')
@foreach ($sections as $section)
    @if ($section['builtin'])
        @include('home.'.$section['type'], ['d' => $section['data']])
    @else
        @include('blocks.'.$section['type'], ['block' => $section['data'], 'id' => $section['id'], 'context' => null])
    @endif
@endforeach
@endsection
