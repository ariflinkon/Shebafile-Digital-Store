{{-- Stripe: a purple bar down the left of the card, logo inside, quiet footer below. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
@include('mail.layouts._head', ['bg' => '#F6F3FB'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F6F3FB">
<tr><td align="center" style="padding:28px 12px 8px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#FFFFFF;border:1px solid #E4DCEF;border-radius:4px">
<tr>
<td width="6" style="width:6px;background:#771095;border-radius:4px 0 0 4px;font-size:0;line-height:0">&nbsp;</td>
<td>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr><td align="{{ $align }}" style="padding:24px 30px 0">
<a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo'] }}" width="136" height="38" alt="{{ $brand['name'] }}" style="display:block;border:0;width:136px;height:auto;max-height:38px{{ $align === 'center' ? ';margin:0 auto' : '' }}"></a>
</td></tr>
@include('mail.layouts._menu', ['menuColor' => '#1B1356', 'menuPad' => '14px 30px 0'])
<tr><td align="{{ $align }}" style="padding:24px 30px 30px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356;text-align:{{ $align }}">
{!! $body !!}
</td></tr>
</table>
</td>
</tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px">
<tr><td align="center" style="padding:20px 8px 26px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#5E5679">
@include('mail.layouts._footer', ['color' => '#5E5679', 'link' => '#771095'])
<br><span style="color:#8C84A6;font-size:11px">{{ __('mail.footer.why') }}</span>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
