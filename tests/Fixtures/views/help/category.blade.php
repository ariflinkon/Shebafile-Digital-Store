{{-- Test stand-in. --}}
<h1>{{ t($category->name) }}</h1>@foreach ($articles as $a)<a href="{{ $a->url() }}">{{ t($a->title) }}</a>@endforeach
