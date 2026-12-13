<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\Storage;

/**
 * Arrangement of the order form on the product page. The form is made of blocks; a layout is the
 * order they appear in. Desktop and mobile can use different layouts (CSS `order`, no duplicated
 * markup). Store default: Products checkout settings; a product can override it.
 */
class CheckoutLayout
{
    /** Form blocks. */
    public const BLOCKS = ['fields', 'note', 'offers', 'consent', 'product', 'pay', 'total', 'button'];

    /** Ready-made arrangements. "classic" is two columns on wide screens (summary on the right). */
    public const PRESETS = [
        'classic' => ['fields', 'offers', 'consent', 'note', 'button', 'pay', 'product', 'total'],
        'button_last' => ['fields', 'note', 'offers', 'product', 'pay', 'total', 'consent', 'button'],
        'summary_first' => ['product', 'total', 'fields', 'offers', 'note', 'consent', 'button', 'pay'],
        'payment_first' => ['pay', 'product', 'fields', 'offers', 'note', 'consent', 'total', 'button'],
        'offers_first' => ['offers', 'product', 'fields', 'note', 'consent', 'total', 'button', 'pay'],
        'compact' => ['product', 'fields', 'offers', 'button', 'pay', 'note', 'consent', 'total'],
    ];

    /** Designs of the checkout page (Admin → Settings → Checkout → Checkout design). */
    public const TEMPLATES = ['modern_split', 'minimal_single', 'stepped_card', 'compact_express'];

    public const DEFAULT_PAY_IMAGE = '/store/img/pay/checkout-pay-with.webp';

    /** @return array<string, string> */
    public static function templateOptions(): array
    {
        return [
            'modern_split' => __('Modern 2-column split: elevated cards, sticky order summary'),
            'minimal_single' => __('Minimal single column: centred card, order summary folds open at the top'),
            'stepped_card' => __('Stepped: numbered sections, pill payment card, trust bar'),
            'compact_express' => __('Compact express: tight grid, payment badge next to the button'),
        ];
    }

    /** The checkout design chosen in the admin. */
    public static function template(): string
    {
        $template = (string) setting('checkout.template', 'modern_split');

        return in_array($template, self::TEMPLATES, true) ? $template : 'modern_split';
    }

    /**
     * Payment picture and its caption (e.g. "bKash, Rocket, Nagad by EPS") shown at checkout and in the product
     * page order form. Both are set in Admin → Settings → Checkout.
     *
     * @return array{image: string, text: ?string}
     */
    public static function paymentBanner(?string $locale = null): array
    {
        $image = setting('checkout.payment_banner_image');
        $text = setting('checkout.show_payment_banner_text', true)
            ? (t(setting('checkout.payment_banner_text'), $locale) ?: __('checkout.payment_banner_default', [], $locale))
            : null;

        return [
            'image' => filled($image) ? (str_starts_with((string) $image, 'http') || str_starts_with((string) $image, '/') ? (string) $image : Storage::disk('uploads')->url($image)) : self::DEFAULT_PAY_IMAGE,
            'text' => filled($text) ? $text : null,
        ];
    }

    /** Blocks in the right-hand column of the classic layout on wide screens. */
    public const SIDE = ['pay', 'product', 'total'];

    /** @return array<string, string> */
    public static function options(bool $withCustom = true): array
    {
        return array_filter([
            'classic' => __('Classic: form left, order summary right (stacked on phones)'),
            'button_last' => __('Fields → product → payment logos → order button at the very bottom'),
            'summary_first' => __('Product and total first, then fields, button last'),
            'payment_first' => __('Payment logos and product first, then fields and button'),
            'offers_first' => __('Linked offers first, then product, fields and button'),
            'compact' => __('Compact: product, fields, button; logos and extras under the button'),
            'custom' => $withCustom ? __('My own order (set below)') : null,
        ]);
    }

    /** @return array<string, string> */
    public static function blockOptions(): array
    {
        return [
            'fields' => __('Customer fields (name, e-mail, phone …)'), 'note' => __('Comment box'),
            'offers' => __('Linked products (order bump, bought together)'), 'consent' => __('Consent, terms and CAPTCHA'),
            'product' => __('Product name and price'), 'pay' => __('Payment gateway logos'),
            'total' => __('Total'), 'button' => __('Order button'),
        ];
    }

    /**
     * @return array{desktop: list<string>, mobile: list<string>, two: bool, od: array<string, int>, om: array<string, int>, side: list<string>}
     */
    public static function for(Product $product): array
    {
        $meta = (array) ($product->meta ?? []);
        $desktopKey = ($meta['checkout_layout'] ?? null) ?: (setting('checkout.layout_desktop') ?: 'classic');
        $mobileKey = ($meta['checkout_layout_mobile'] ?? null) ?: (setting('checkout.layout_mobile') ?: 'same');
        if ($mobileKey === 'same') {
            $mobileKey = $desktopKey;
        }

        $desktop = static::blocks($desktopKey);
        $mobile = static::blocks($mobileKey);
        $two = $desktopKey === 'classic';

        return [
            'desktop' => $desktop,
            'mobile' => $mobile,
            'two' => $two,
            'od' => array_flip($desktop),
            'om' => array_flip($mobile),
            'side' => $two ? static::SIDE : [],
        ];
    }

    /** @return list<string> */
    public static function blocks(string $key): array
    {
        if ($key === 'custom') {
            $order = array_values(array_unique(array_filter(array_map(
                fn ($row) => is_array($row) ? ($row['block'] ?? null) : $row,
                (array) setting('checkout.layout_custom', [])
            ), fn ($b) => in_array($b, static::BLOCKS, true))));

            // Blocks left out of the custom list still show, at the end (the button never disappears).
            return [...$order, ...array_values(array_diff(static::BLOCKS, $order))];
        }

        return static::PRESETS[$key] ?? static::PRESETS['classic'];
    }
}
