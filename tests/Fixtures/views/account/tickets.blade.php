{{-- Test stand-in. --}}
@foreach ($tickets as $t)<a>{{ $t->number }} {{ $t->subject }}</a>@endforeach
