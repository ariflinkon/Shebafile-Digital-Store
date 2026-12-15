{{-- Spotlight: deep indigo header and footer bands, logo and menu centred, purple accent line, white body. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
@include('mail.layouts._head', ['bg' => '#EFE3F6'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#EFE3F6">
<tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#FFFFFF;border-radius:4px">
<tr><td align="center" style="background:#1B1356;border-radius:4px 4px 0 0;padding:28px 24px 18px">
<a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo_white'] }}" width="156" height="42" alt="{{ $brand['name'] }}" style="display:block;border:0;width:156px;height:auto;max-height:42px;margin:0 auto"></a>
</td></tr>
@include('mail.layouts._menu', ['menuColor' => '#E3DAF5', 'menuPad' => '0 24px 20px;background:#1B1356'])
<tr><td style="height:3px;line-height:3px;font-size:3px;background:#771095">&nbsp;</td></tr>
<tr><td align="{{ $align }}" style="padding:34px 36px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356;text-align:{{ $align }}">
{!! $body !!}
</td></tr>
<tr><td align="center" style="background:#1B1356;border-radius:0 0 4px 4px;padding:24px 28px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#C9BEEA;text-align:center">
<img src="{{ $brand['logo_white'] }}" width="96" height="26" alt="" style="display:block;border:0;width:96px;height:auto;margin:0 auto 12px;opacity:.9">
@include('mail.layouts._footer', ['color' => '#C9BEEA', 'link' => '#FFFFFF', 'strong' => '#FFFFFF'])
<br><span style="color:#8F86B8;font-size:11px">{{ __('mail.footer.why') }}</span>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
