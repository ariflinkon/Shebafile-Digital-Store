{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($urls as $u)
<url>
<loc>{{ $u['loc'] }}</loc>
@if ($u['lastmod'])<lastmod>{{ $u['lastmod']->toAtomString() }}</lastmod>
@endif
@foreach ($locales as $code => $meta)
<xhtml:link rel="alternate" hreflang="{{ $meta['hreflang'] }}" href="{{ isset($u['model']) ? $u['model']->url($code) : url('/').'?lang='.$code }}"/>
@endforeach
</url>
@endforeach
</urlset>
