{{-- Test stand-in. --}}
@foreach ($cards as $c)<p>{{ $c->code }} {{ $c->balance }}</p>@endforeach
