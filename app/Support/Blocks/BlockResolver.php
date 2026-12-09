<?php

namespace App\Support\Blocks;

use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Turns block-builder JSON into data ready for the views:
 *   - {"bn": "...", "en": "..."} values become the visitor's language,
 *   - image paths become URLs, video links become embed URLs,
 *   - product blocks get their products.
 * Each block renders with view "blocks.{type}" and receives $block (the data), $context (product or null).
 */
class BlockResolver
{
    public const TYPES = ['hero', 'rich_text', 'features', 'image', 'video', 'gallery', 'faq', 'testimonials',
        'cta', 'products', 'buy_box', 'stats', 'steps', 'countdown', 'custom_html'];

    /** @return list<array{type: string, id: string, data: array}> */
    public function resolve(?array $blocks, ?Product $context = null, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $out = [];
        foreach (array_values($blocks ?? []) as $i => $block) {
            $type = $block['type'] ?? null;
            if (! in_array($type, self::TYPES, true) || ! empty($block['data']['hidden'])) {
                continue;
            }
            $data = $this->localize($block['data'] ?? [], $locale);
            $data = $this->{'prepare'.Str::studly($type)}($data, $context);
            if ($data === null) {
                continue;
            }
            $out[] = ['type' => $type, 'id' => Str::slug($data['anchor'] ?? '') ?: $type.'-'.($i + 1), 'data' => $data];
        }

        return $out;
    }

    /** Replace every {"bn", "en"} pair (at any depth) with the text for $locale. */
    protected function localize(array $data, string $locale): array
    {
        $codes = array_keys(config('shebafile.locales'));
        foreach ($data as $key => $value) {
            if (is_array($value) && $value !== [] && array_diff(array_keys($value), $codes) === []) {
                $data[$key] = t($value, $locale);
            } elseif (is_array($value)) {
                $data[$key] = $this->localize($value, $locale);
            }
        }

        return $data;
    }

    protected function image(?string $path): ?string
    {
        return Product::imageUrl($path);
    }

    protected function prepareHero(array $d): array
    {
        $d['image_url'] = $this->image($d['image'] ?? null);

        return $d;
    }

    protected function prepareRichText(array $d): ?array
    {
        return filled($d['content'] ?? null) ? $d : null;
    }

    protected function prepareFeatures(array $d): ?array
    {
        $d['items'] = array_values($d['items'] ?? []);

        return $d['items'] ? $d : null;
    }

    protected function prepareImage(array $d): ?array
    {
        $d['image_url'] = $this->image($d['image'] ?? null);

        return $d['image_url'] ? $d : null;
    }

    protected function prepareVideo(array $d): ?array
    {
        $d['embed_url'] = static::embedUrl($d['url'] ?? '');

        return $d['embed_url'] ? $d : null;
    }

    protected function prepareGallery(array $d): ?array
    {
        $d['image_urls'] = array_values(array_filter(array_map(fn ($p) => $this->image($p), (array) ($d['images'] ?? []))));

        return $d['image_urls'] ? $d : null;
    }

    protected function prepareFaq(array $d): ?array
    {
        $d['items'] = array_values(array_filter($d['items'] ?? [], fn ($i) => filled($i['question'] ?? null)));

        return $d['items'] ? $d : null;
    }

    protected function prepareTestimonials(array $d): ?array
    {
        $d['items'] = array_map(fn ($i) => $i + ['photo_url' => $this->image($i['photo'] ?? null)], array_values($d['items'] ?? []));

        return $d['items'] ? $d : null;
    }

    protected function prepareCta(array $d): array
    {
        return $d;
    }

    protected function prepareProducts(array $d, ?Product $context): ?array
    {
        $limit = min(24, max(1, (int) ($d['limit'] ?? 8)));
        $query = Product::query()->live()->inCatalog()->when($context, fn ($q) => $q->whereKeyNot($context->id));
        $ids = array_map('intval', (array) ($d['product_ids'] ?? []));

        $products = match ($d['source'] ?? 'manual') {
            'category' => $query->whereHas('categories', fn ($q) => $q->whereKey((int) ($d['category_id'] ?? 0)))
                ->orderByDesc('sales_count')->limit($limit)->get(),
            'featured' => $query->where('is_featured', true)->latest('published_at')->limit($limit)->get(),
            'bestsellers' => $query->orderByDesc('sales_count')->limit($limit)->get(),
            'latest' => $query->latest('published_at')->limit($limit)->get(),
            default => $query->whereIn('id', $ids)->get()->sortBy(fn ($p) => array_search($p->id, $ids, true))->values(),
        };
        $d['products'] = $products;

        return $products->isNotEmpty() ? $d : null;
    }

    protected function prepareBuyBox(array $d, ?Product $context): ?array
    {
        $d['product'] = filled($d['product_id'] ?? null) ? Product::query()->live()->find($d['product_id']) : $context;

        return $d['product'] ? $d : null;
    }

    protected function prepareStats(array $d): ?array
    {
        $d['items'] = array_values($d['items'] ?? []);

        return $d['items'] ? $d : null;
    }

    protected function prepareSteps(array $d): ?array
    {
        return $this->prepareStats($d);
    }

    protected function prepareCountdown(array $d): ?array
    {
        if (($d['mode'] ?? 'fixed') === 'evergreen') {
            // Per-visitor timer: the view starts it on the first visit (stored in the browser) and hides it at zero.
            $d['hours'] = max(1, min(720, (int) ($d['hours'] ?? 24)));
            $d['ends_at_iso'] = null;

            return $d;
        }
        $d['mode'] = 'fixed';
        $ends = filled($d['ends_at'] ?? null) ? now()->parse($d['ends_at']) : null;
        if (! $ends || $ends->isPast()) {
            return null; // an expired countdown is hidden automatically
        }
        $d['ends_at_iso'] = $ends->toIso8601String();

        return $d;
    }

    /** Raw HTML, CSS and JS written by staff; shown as is (the view prints html/css/js unescaped). */
    protected function prepareCustomHtml(array $d): ?array
    {
        return filled($d['html'] ?? null) || filled($d['js'] ?? null) ? $d : null;
    }

    /** YouTube / Vimeo / Facebook link → privacy-friendly embed URL. */
    public static function embedUrl(string $url): ?string
    {
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }
        if (preg_match('~^https://(www\.)?facebook\.com/.+/videos/~', $url)) {
            return 'https://www.facebook.com/plugins/video.php?href='.rawurlencode($url);
        }

        return null;
    }
}
