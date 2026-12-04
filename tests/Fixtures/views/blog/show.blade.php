{{-- Test stand-in. --}}
<h1>{{ t($post->title) }}</h1>{!! t($post->body) !!}@foreach ($products as $p)<p>{{ t($p->name) }}</p>@endforeach
