{{-- Test stand-in. --}}
@foreach ($categories as $c)<h2>{{ t($c->name) }}</h2>@endforeach @foreach ($popular as $a)<a href="{{ $a->url() }}">{{ t($a->title) }}</a>@endforeach
