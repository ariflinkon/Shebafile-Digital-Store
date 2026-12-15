{{-- Edge: full-width deep indigo header and footer bars from edge to edge, centred logo and menu, open white body. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
@include('mail.layouts._head', ['bg' => '#FFFFFF'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFFFF">
<tr><td align="center" style="background:#1B1356;padding:26px 16px 20px;border-bottom:4px solid #771095">
<a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo_white'] }}" width="150" height="41" alt="{{ $brand['name'] }}" style="display:block;border:0;width:150px;height:auto;max-height:41px;margin:0 auto"></a>
@if ($menu)<p style="margin:14px 0 0;font-family:{{ $font }};font-size:13px;line-height:20px;font-weight:600;text-align:center">@foreach ($brand['menu'] as $label => $url)@if (! $loop->first)<span style="color:#8F86B8">&nbsp;&nbsp;·&nbsp;&nbsp;</span>@endif<a href="{{ $url }}" target="_blank" style="color:#E3DAF5;text-decoration:none">{{ $label }}</a>@endforeach</p>@endif
</td></tr>
<tr><td align="center" style="padding:36px 16px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:580px">
<tr><td align="{{ $align }}" style="font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356;text-align:{{ $align }}">
{!! $body !!}
</td></tr>
</table>
</td></tr>
<tr><td align="center" style="background:#1B1356;padding:26px 16px 30px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#C9BEEA;text-align:center">
@include('mail.layouts._footer', ['color' => '#C9BEEA', 'link' => '#FFFFFF', 'strong' => '#FFFFFF'])
<br><span style="color:#8F86B8;font-size:11px">{{ __('mail.footer.why') }}</span>
</td></tr>
</table>
</body>
</html>
