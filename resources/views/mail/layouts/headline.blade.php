{{-- Headline: indigo hero band with the centred logo and the subject as a big centred heading, white body, indigo footer. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
@include('mail.layouts._head', ['bg' => '#F6F3FB'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F6F3FB">
<tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#FFFFFF;border-radius:4px;border:1px solid #E4DCEF">
<tr><td align="center" style="background:#1B1356;border-radius:4px 4px 0 0;padding:30px 28px 34px;text-align:center">
<a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo_white'] }}" width="140" height="38" alt="{{ $brand['name'] }}" style="display:block;border:0;width:140px;height:auto;max-height:38px;margin:0 auto"></a>
<p style="margin:22px 0 0;font-family:{{ $font }};font-size:24px;line-height:32px;font-weight:700;color:#FFFFFF">{{ $title }}</p>
<p style="margin:12px auto 0;width:48px;height:3px;line-height:3px;font-size:3px;background:#C24BE6">&nbsp;</p>
</td></tr>
@include('mail.layouts._menu', ['menuColor' => '#1B1356', 'menuPad' => '14px 28px;border-bottom:1px solid #E4DCEF'])
<tr><td align="{{ $align }}" style="padding:32px 36px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356;text-align:{{ $align }}">
{!! $body !!}
</td></tr>
<tr><td align="center" style="background:#1B1356;border-radius:0 0 4px 4px;padding:22px 28px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#C9BEEA;text-align:center">
@include('mail.layouts._footer', ['color' => '#C9BEEA', 'link' => '#FFFFFF', 'strong' => '#FFFFFF'])
<br><span style="color:#8F86B8;font-size:11px">{{ __('mail.footer.why') }}</span>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
