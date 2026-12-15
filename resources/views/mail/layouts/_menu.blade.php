{{-- Optional centred link row under the logo (Settings → E-mail → E-mail design → header menu). $menuColor, $menuPad. --}}
@if ($menu)
<tr><td align="center" style="padding:{{ $menuPad ?? '0 4px 16px' }};font-family:{{ $font }};font-size:13px;line-height:20px;font-weight:600;text-align:center">
@foreach ($brand['menu'] as $label => $url)@if (! $loop->first)<span style="color:{{ $menuColor }};opacity:.5">&nbsp;&nbsp;·&nbsp;&nbsp;</span>@endif<a href="{{ $url }}" target="_blank" style="color:{{ $menuColor }};text-decoration:none">{{ $label }}</a>@endforeach
</td></tr>
@endif
