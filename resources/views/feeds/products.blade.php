{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">
<channel>
<title>{{ t(setting('general.site_name'), $locale) }}</title>
<link>{{ url('/') }}</link>
<description>{{ t(setting('general.site_name'), $locale) }}</description>
@foreach ($products as $product)
@php
    $sale = $product->isOnSale();
    $description = trim(strip_tags(t($product->short_description, $locale) ?: t($product->description, $locale))) ?: t($product->name, $locale);
@endphp
<item>
<g:id>{{ $product->sku ?: $product->id }}</g:id>
<g:title>{{ \Illuminate\Support\Str::limit(t($product->name, $locale), 150, '') }}</g:title>
<g:description>{{ \Illuminate\Support\Str::limit($description, 4900, '') }}</g:description>
<g:link>{{ $product->url($locale === 'bn' ? null : $locale) }}</g:link>
@if ($image = \App\Models\Product::imageUrl($product->thumbnail))
<g:image_link>{{ $image }}</g:image_link>
@endif
@foreach (array_slice((array) $product->gallery, 0, 10) as $extra)
<g:additional_image_link>{{ \App\Models\Product::imageUrl($extra) }}</g:additional_image_link>
@endforeach
<g:availability>{{ $product->is_preorder ? 'preorder' : 'in_stock' }}</g:availability>
<g:condition>new</g:condition>
<g:price>{{ $price((float) $product->regular_price) }}</g:price>
@if ($sale)
<g:sale_price>{{ $price((float) $product->price()) }}</g:sale_price>
@endif
<g:brand>{{ t(setting('general.site_name'), 'en') }}</g:brand>
<g:identifier_exists>no</g:identifier_exists>
@if ($category = $product->categories->first())
<g:product_type>{{ t($category->name, $locale) }}</g:product_type>
@endif
<g:custom_label_0>{{ $product->type }}</g:custom_label_0>
</item>
@endforeach
</channel>
</rss>
