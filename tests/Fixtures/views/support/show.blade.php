{{-- Test stand-in. --}}
<h1>{{ $ticket->number }} {{ $ticket->subject }}</h1>@foreach ($messages as $m)<div>{{ $m->authorName() }}: {{ $m->body }}</div>@endforeach
