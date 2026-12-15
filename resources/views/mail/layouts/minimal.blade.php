{{-- Minimal: plain white page like a personal letter, logo on the left, hairline rules, no card. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
@include('mail.layouts._head', ['bg' => '#FFFFFF'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFFFF">
<tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px">
<tr><td style="padding:0 0 18px;border-bottom:1px solid #E4DCEF" align="{{ $align }}">
<a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo'] }}" width="128" height="36" alt="{{ $brand['name'] }}" style="display:block;border:0;width:128px;height:auto;max-height:36px{{ $align === 'center' ? ';margin:0 auto' : '' }}"></a>
</td></tr>
@include('mail.layouts._menu', ['menuColor' => '#1B1356', 'menuPad' => '14px 0 0'])
<tr><td align="{{ $align }}" style="padding:28px 0 8px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356;text-align:{{ $align }}">
{!! $body !!}
</td></tr>
<tr><td style="padding:18px 0 0;border-top:1px solid #E4DCEF;font-family:{{ $font }};font-size:12px;line-height:19px;color:#5E5679" align="{{ $align }}">
@include('mail.layouts._footer', ['color' => '#5E5679', 'link' => '#771095'])
<br><span style="color:#8C84A6;font-size:11px">{{ __('mail.footer.why') }}</span>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
