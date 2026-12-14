{{-- Branded wrapper for every store e-mail (App\Services\Mail\BrandedMail): $body (HtmlString), $preheader, $title, $brand.
     Table layout, inline styles only, no web fonts or external CSS: small, fast and safe from Gmail clipping. --}}
@php($font = \App\Services\Mail\BrandedMail::FONT)
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#F6F3FB;-webkit-text-size-adjust:100%;font-family:{{ $font }};color:#1B1356">
@if (filled($preheader))<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#F6F3FB;opacity:0">{{ $preheader }}&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F6F3FB">
<tr><td align="center" style="padding:28px 12px 8px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px">
<tr><td style="padding:0 4px 16px" align="left">
<a href="{{ $brand['url'] }}" target="_blank" style="text-decoration:none"><img src="{{ $brand['logo'] }}" width="150" height="42" alt="{{ $brand['name'] }}" style="display:block;border:0;width:150px;height:auto;max-height:42px"></a>
</td></tr>
<tr><td style="background:#FFFFFF;border:1px solid #E4DCEF;border-top:3px solid #771095;border-radius:4px;padding:30px 32px 30px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#1B1356">
{!! $body !!}
</td></tr>
<tr><td style="padding:20px 8px 6px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#5E5679" align="center">
<b style="color:#1B1356">{{ $brand['name'] }}</b>@if ($brand['address']) · {{ $brand['address'] }}@endif<br>
@if ($brand['support']){{ __('mail.footer.help') }} <a href="mailto:{{ $brand['support'] }}" style="color:#771095;text-decoration:none">{{ $brand['support'] }}</a>@if ($brand['phone']) · {{ $brand['phone'] }}@endif<br>@endif
<a href="{{ $brand['url'] }}" style="color:#5E5679;text-decoration:underline">{{ $brand['host'] }}</a> · <a href="{{ $brand['account'] }}" style="color:#5E5679;text-decoration:underline">{{ __('mail.footer.account') }}</a>@if ($brand['help']) · <a href="{{ $brand['help'] }}" style="color:#5E5679;text-decoration:underline">{{ __('mail.footer.help_center') }}</a>@endif
</td></tr>
<tr><td style="padding:4px 8px 24px;font-family:{{ $font }};font-size:11px;line-height:17px;color:#8C84A6" align="center">{{ __('mail.footer.why') }}</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
