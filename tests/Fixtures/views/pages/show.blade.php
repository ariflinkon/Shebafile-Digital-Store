{{-- Test stand-in; the real view comes with the storefront design. --}}
<h1>{{ t($page->title) }}</h1>@foreach ($blocks as $b)[{{ $b['type'] }}]@endforeach
