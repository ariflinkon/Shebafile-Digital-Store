{{-- Test stand-in. --}}
@foreach ($products as $p)<p>{{ t($p->name) }}</p>@endforeach
