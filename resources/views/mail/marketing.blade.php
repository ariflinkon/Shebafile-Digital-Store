<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;background:#EFE3F6;font-family:Inter,Arial,sans-serif;color:#1B1356">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EFE3F6;padding:24px 12px">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border-radius:8px">
<tr><td style="padding:20px 24px;border-bottom:1px solid #eee"><strong style="font-size:18px;color:#771095">{{ t(setting('general.site_name')) }}</strong></td></tr>
<tr><td style="padding:24px;font-size:15px;line-height:1.6">{!! $bodyHtml !!}</td></tr>
<tr><td style="padding:16px 24px;border-top:1px solid #eee;font-size:12px;color:#6b6290">
    {{ t(setting('general.site_name')) }} · <a href="{{ url('/') }}" style="color:#6b6290">{{ parse_url(url('/'), PHP_URL_HOST) }}</a>
    @if ($unsubscribeUrl) · <a href="{{ $unsubscribeUrl }}" style="color:#6b6290">{{ __('marketing.unsubscribe') }}</a>@endif
</td></tr>
</table>
</td></tr>
</table>
<img src="{{ $openPixel }}" width="1" height="1" alt="" style="display:block;border:0">
</body>
</html>
