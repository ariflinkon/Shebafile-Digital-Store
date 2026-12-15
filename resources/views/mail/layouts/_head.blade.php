{{-- Shared <head> and hidden preheader of the e-mail layouts: $title, $preheader, $font, $bg. --}}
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
<body style="margin:0;padding:0;background:{{ $bg }};-webkit-text-size-adjust:100%;font-family:{{ $font }};color:#1B1356">
@if (filled($preheader))<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:{{ $bg }};opacity:0">{{ $preheader }}&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>@endif
