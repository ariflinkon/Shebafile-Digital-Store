{{-- Classic: logo above a white card with a purple top edge, footer centred below. $body, $preheader, $title, $brand. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
@include('mail.layouts._head', ['bg' => '#F6F3FB'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F6F3FB">
<tr><td align="center" style="padding:28px 12px 8px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px">
<tr><td style="padding:0 4px 16px" align="{{ $align }}">
<a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo'] }}" width="150" height="42" alt="{{ $brand['name'] }}" style="display:block;border:0;width:150px;height:auto;max-height:42px{{ $align === 'center' ? ';margin:0 auto' : '' }}"></a>
</td></tr>
@include('mail.layouts._menu', ['menuColor' => '#1B1356'])
<tr><td align="{{ $align }}" style="background:#FFFFFF;border:1px solid #E4DCEF;border-top:3px solid #771095;border-radius:4px;padding:30px 32px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356;text-align:{{ $align }}">
{!! $body !!}
</td></tr>
<tr><td style="padding:20px 8px 6px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#5E5679" align="center">
@include('mail.layouts._footer', ['color' => '#5E5679', 'link' => '#771095'])
</td></tr>
<tr><td style="padding:4px 8px 24px;font-family:{{ $font }};font-size:11px;line-height:17px;color:#8C84A6" align="center">{{ __('mail.footer.why') }}</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
