{{-- Banner: deep indigo header band with the white logo inside the card, lavender footer band. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
@include('mail.layouts._head', ['bg' => '#EFE3F6'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#EFE3F6">
<tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#FFFFFF;border-radius:4px">
<tr><td style="background:#1B1356;border-radius:4px 4px 0 0;padding:22px 32px" align="left">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td align="left"><a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo_white'] }}" width="140" height="38" alt="{{ $brand['name'] }}" style="display:block;border:0;width:140px;height:auto;max-height:38px"></a></td>
<td align="right" style="font-family:{{ $font }};font-size:12px;line-height:18px;color:#C9BEEA">{{ $brand['host'] }}</td>
</tr></table>
</td></tr>
@include('mail.layouts._menu', ['menuColor' => '#E3DAF5', 'menuPad' => '0 32px 16px;background:#1B1356'])
<tr><td style="height:4px;line-height:4px;font-size:4px;background:#771095">&nbsp;</td></tr>
<tr><td align="{{ $align }}" style="padding:32px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356;text-align:{{ $align }}">
{!! $body !!}
</td></tr>
<tr><td style="background:#F6F3FB;border-top:1px solid #E4DCEF;border-radius:0 0 4px 4px;padding:20px 32px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#5E5679" align="left">
@include('mail.layouts._footer', ['color' => '#5E5679', 'link' => '#771095'])
<br><span style="color:#8C84A6;font-size:11px">{{ __('mail.footer.why') }}</span>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
