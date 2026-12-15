{{-- Framed: white page, card in a 2px indigo frame, logo left with the site name right, indigo footer strip. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
@include('mail.layouts._head', ['bg' => '#FFFFFF'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFFFF">
<tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;border:2px solid #1B1356;border-radius:4px">
<tr><td style="padding:20px 28px;border-bottom:2px solid #1B1356">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td align="{{ $align === 'center' ? 'center' : 'left' }}"><a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo'] }}" width="136" height="38" alt="{{ $brand['name'] }}" style="display:block;border:0;width:136px;height:auto;max-height:38px{{ $align === 'center' ? ';margin:0 auto' : '' }}"></a></td>
@if ($align !== 'center')<td align="right" style="font-family:{{ $font }};font-size:12px;line-height:18px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#771095">{{ $brand['host'] }}</td>@endif
</tr></table>
</td></tr>
@include('mail.layouts._menu', ['menuColor' => '#1B1356', 'menuPad' => '12px 28px;border-bottom:1px solid #E4DCEF'])
<tr><td align="{{ $align }}" style="padding:30px 28px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356;text-align:{{ $align }}">
{!! $body !!}
</td></tr>
<tr><td align="{{ $align }}" style="background:#1B1356;padding:18px 28px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#C9BEEA;text-align:{{ $align }}">
@include('mail.layouts._footer', ['color' => '#C9BEEA', 'link' => '#FFFFFF', 'strong' => '#FFFFFF'])
</td></tr>
</table>
<p style="margin:12px 0 0;font-family:{{ $font }};font-size:11px;line-height:17px;color:#8C84A6">{{ __('mail.footer.why') }}</p>
</td></tr>
</table>
</body>
</html>
