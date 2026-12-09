{{-- Test stand-in. --}}
<form>@foreach ($categories as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</form>
