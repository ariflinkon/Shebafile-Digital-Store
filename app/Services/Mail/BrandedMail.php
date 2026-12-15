<?php

namespace App\Services\Mail;

use App\Models\Entitlement;
use App\Models\Order;
use App\Models\ProductFile;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * The store's e-mail look: logo header, white card, address + support footer. Table layout with inline styles only
 * (no external CSS, no web fonts, no images except the small logo), so a whole e-mail stays around 6–15 KB.
 * Also builds the reusable blocks (buttons, product list, Drive links, login box) used by the order e-mails.
 */
class BrandedMail
{
    public const FONT = "'Segoe UI',Roboto,'Helvetica Neue',Arial,'Noto Sans Bengali','Nirmala UI',sans-serif";

    protected const P = 'margin:0 0 14px;font-size:15px;line-height:24px;color:#1B1356';

    /** Layout styles (resources/views/mail/layouts): one is the store default, any template can pick another. */
    public const STYLES = [
        'classic' => 'Classic: logo above a white card',
        'banner' => 'Banner: indigo header band',
        'minimal' => 'Minimal: plain letter, no card',
        'receipt' => 'Receipt: narrow centred slip',
        'colored' => 'Colored: brand purple background',
        'midnight' => 'Midnight: deep indigo background',
        'lavender' => 'Lavender: soft card on white',
        'framed' => 'Framed: indigo frame and footer strip',
        'stripe' => 'Stripe: purple bar down the side',
        'spotlight' => 'Spotlight: deep header and footer, logo in the middle',
        'headline' => 'Headline: deep hero band with the subject as a big title',
        'edge' => 'Edge: full-width deep header and footer bars',
    ];

    public const THEMES = ['light' => 'Light', 'dark' => 'Dark'];

    /** Dark version: the light palette swapped for the brand's deep colours (exact inline values only). */
    protected const DARK = [
        'color:#1B1356' => 'color:#F1ECFB',
        'color:#5E5679' => 'color:#BDB4DD',
        'color:#8C84A6' => 'color:#9188BD',
        'color:#771095' => 'color:#DDA8F5',
        'background:#FFFFFF' => 'background:#17114A',
        'background:#F6F3FB' => 'background:#0D0A2B',
        'background:#EFE3F6' => 'background:#0D0A2B',
        'background:#EEF8F2' => 'background:#0F3324',
        'background:#FDF0F2' => 'background:#3A1020',
        '#241A66' => '#402B99',
        '#E4DCEF' => '#2E2570',
        '#EFE3F6' => '#2E2570',
        '#CDBFE0' => '#4A3F99',
        '#BFE3CD' => '#1D5A3E',
        '#F3C4CC' => '#6B2236',
        'content="light"' => 'content="dark"',
    ];

    public static function themeOptions(): array
    {
        return collect(self::THEMES)->map(fn ($label) => __($label))->all();
    }

    public static function theme(?string $theme = null): string
    {
        foreach ([$theme, setting('mail.template_theme')] as $candidate) {
            if (is_string($candidate) && isset(self::THEMES[$candidate])) {
                return $candidate;
            }
        }

        return 'light';
    }

    /** Alignment of the text and buttons inside the e-mail (any style). */
    public const ALIGNS = ['left' => 'Left', 'center' => 'Center (text and buttons in the middle)'];

    public static function alignOptions(): array
    {
        return collect(self::ALIGNS)->map(fn ($label) => __($label))->all();
    }

    public static function align(?string $align = null): string
    {
        foreach ([$align, setting('mail.template_align')] as $candidate) {
            if (is_string($candidate) && isset(self::ALIGNS[$candidate])) {
                return $candidate;
            }
        }

        return 'left';
    }

    public static function styleOptions(): array
    {
        return collect(self::STYLES)->map(fn ($label) => __($label))->all();
    }

    /** The template's own style, else the store default (Settings → E-mail), else classic. */
    public static function style(?string $style = null): string
    {
        foreach ([$style, setting('mail.template_style')] as $candidate) {
            if (is_string($candidate) && isset(self::STYLES[$candidate])) {
                return $candidate;
            }
        }

        return 'classic';
    }

    /** Wrap body HTML in the branded layout. */
    public static function wrap(string $body, ?string $preheader = null, ?string $title = null, ?string $style = null, ?string $align = null, ?string $theme = null): string
    {
        $align = static::align($align);
        $dark = static::theme($theme) === 'dark';
        // Button tables carry a marker: centred e-mails centre them, otherwise it is just removed.
        $body = $align === 'center'
            ? preg_replace('/<table role="presentation" data-sfbtn( cellpadding="0" cellspacing="0" border="0") style="margin:(\S+) \S+ (\S+)"/', '<table role="presentation" align="center"$1 style="margin:$2 auto $3"', $body)
            : str_replace('<table role="presentation" data-sfbtn', '<table role="presentation"', $body);

        $brand = static::brand();
        if ($dark) {
            $brand['logo'] = $brand['logo_white'];
        }
        $html = view('mail.layouts.'.static::style($style), [
            'align' => $align,
            'menu' => (bool) setting('mail.template_menu', false),
            'body' => new HtmlString($body),
            'preheader' => $preheader,
            'title' => $title ?: static::siteName(),
            'brand' => $brand,
        ])->render();

        return $dark ? strtr($html, self::DARK) : $html;
    }

    /** A notification's MailMessage (greeting, lines, button …) in the branded layout. */
    public static function render(MailMessage $message): string
    {
        return static::wrap(static::body($message), $message->viewData['preheader'] ?? null, $message->subject, $message->viewData['style'] ?? null, $message->viewData['align'] ?? null, $message->viewData['theme'] ?? null);
    }

    /** The message's content without the layout (also the {content} placeholder of custom HTML templates). */
    public static function body(MailMessage $message): string
    {
        $html = '';
        if (filled($message->greeting)) {
            $html .= '<p style="margin:0 0 16px;font-size:17px;line-height:26px;font-weight:600;color:#1B1356">'.e($message->greeting).'</p>';
        }
        foreach ($message->introLines as $line) {
            $html .= static::line($line);
        }
        $html .= static::actionButton($message);
        foreach ($message->outroLines as $line) {
            $html .= static::line($line);
        }
        if (filled($message->salutation)) {
            $html .= '<p style="margin:22px 0 0;font-size:15px;line-height:24px;color:#5E5679">'.nl2br(e($message->salutation)).'</p>';
        }
        if ($message->actionText && $message->actionUrl) {
            $html .= '<p style="margin:24px 0 0;padding-top:16px;border-top:1px solid #E4DCEF;font-size:12px;line-height:18px;color:#5E5679">'
                .e(__('mail.button_fallback', ['action' => $message->actionText])).'<br><a href="'.e($message->actionUrl).'" style="color:#771095;word-break:break-all">'.e($message->actionUrl).'</a></p>';
        }

        return $html;
    }

    /** The message's main button ('' when it has none). */
    public static function actionButton(MailMessage $message): string
    {
        if (! $message->actionText || ! $message->actionUrl) {
            return '';
        }
        $variant = $message->level === 'error' ? 'alert' : ($message->level === 'success' ? 'success' : 'primary');

        return static::button($message->actionText, $message->actionUrl, $variant, '6px 0 22px');
    }

    /** One paragraph. Htmlable lines are blocks (already safe HTML); text lines allow **bold**, `code` and [links](url). */
    public static function line(mixed $line): string
    {
        if ($line instanceof Htmlable) {
            return $line->toHtml();
        }

        return '<p style="'.self::P.'">'.static::inline((string) $line).'</p>';
    }

    public static function inline(string $text): string
    {
        $html = e($text);
        $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
        $html = preg_replace('/`([^`]+)`/', '<code style="font-family:Consolas,Menlo,monospace;font-size:14px;background:#F6F3FB;border:1px solid #E4DCEF;border-radius:3px;padding:1px 5px">$1</code>', $html);
        $html = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', fn ($m) => preg_match('#^(https?:|mailto:)#i', html_entity_decode($m[2]))
            ? '<a href="'.$m[2].'" style="color:#771095;text-decoration:underline">'.$m[1].'</a>' : $m[1], $html);

        return nl2br($html, false);
    }

    /** Bulletproof table button. Variants: primary, secondary, drive, success, alert. */
    public static function button(string $text, string $url, string $variant = 'primary', string $margin = '0 0 18px'): string
    {
        [$bg, $fg, $border] = match ($variant) {
            'secondary' => ['#FFFFFF', '#1B1356', '#CDBFE0'],
            'drive' => ['#241A66', '#FFFFFF', '#241A66'],
            'success' => ['#13804A', '#FFFFFF', '#13804A'],
            'alert' => ['#D3263F', '#FFFFFF', '#D3263F'],
            default => ['#771095', '#FFFFFF', '#771095'],
        };
        $small = $variant === 'drive';

        return '<table role="presentation" data-sfbtn cellpadding="0" cellspacing="0" border="0" style="margin:'.$margin.'"><tr><td align="center" style="border-radius:4px;background:'.$bg.'">'
            .'<a href="'.e($url).'" target="_blank" style="display:inline-block;padding:'.($small ? '10px 16px' : '12px 22px').';border:1px solid '.$border.';border-radius:4px;background:'.$bg.';color:'.$fg.';font-family:'.e(self::FONT).';font-size:'.($small ? 14 : 15).'px;line-height:20px;font-weight:600;text-decoration:none">'
            .e($text).'</a></td></tr></table>';
    }

    public static function label(string $text): string
    {
        return '<p style="margin:0 0 8px;font-size:12px;line-height:16px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#771095">'.e($text).'</p>';
    }

    /** Boxed block. Variants: soft (lavender), creds (white with purple edge), success, alert. */
    public static function panel(string $inner, string $variant = 'soft'): string
    {
        $style = match ($variant) {
            'creds' => 'background:#FFFFFF;border:1px solid #E4DCEF;border-left:3px solid #771095',
            'success' => 'background:#EEF8F2;border:1px solid #BFE3CD;border-left:3px solid #13804A',
            'alert' => 'background:#FDF0F2;border:1px solid #F3C4CC;border-left:3px solid #D3263F',
            default => 'background:#F6F3FB;border:1px solid #E4DCEF',
        };

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px"><tr><td align="left" style="'.$style.';border-radius:4px;padding:16px 18px;text-align:left">'.$inner.'</td></tr></table>';
    }

    /** Order lines with prices and the total. */
    public static function productList(Order $order): string
    {
        $order->loadMissing('items');
        $rows = '';
        foreach ($order->items as $item) {
            $name = e($item->name).($item->quantity > 1 ? ' <span style="color:#5E5679">× '.(int) $item->quantity.'</span>' : '');
            $rows .= '<tr><td align="left" style="padding:10px 0;border-bottom:1px solid #E4DCEF;font-size:14px;line-height:21px;color:#1B1356;text-align:left">'.$name.'</td>'
                .'<td align="right" style="padding:10px 0 10px 12px;border-bottom:1px solid #E4DCEF;font-size:14px;line-height:21px;color:#1B1356;white-space:nowrap">'.e(money($item->total, 'BDT', false)).'</td></tr>';
        }
        if ((float) $order->discount_total > 0) {
            $rows .= '<tr><td align="left" style="padding:8px 0 0;font-size:14px;color:#13804A;text-align:left">'.e(__('mail.discount')).'</td><td align="right" style="padding:8px 0 0;font-size:14px;color:#13804A;white-space:nowrap">− '.e(money($order->discount_total, 'BDT', false)).'</td></tr>';
        }
        $rows .= '<tr><td align="left" style="padding:10px 0 0;font-size:15px;font-weight:700;color:#1B1356;text-align:left">'.e(__('mail.total')).'</td><td align="right" style="padding:10px 0 0;font-size:15px;font-weight:700;color:#1B1356;white-space:nowrap">'.e(money($order->total, 'BDT', false)).'</td></tr>';

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px">'.$rows.'</table>';
    }

    /**
     * Each bought product with its Google Drive / external links as buttons. Uploaded files (no external link) are
     * reached through the downloads page, so the button there is shown once for them.
     *
     * @param  Collection<int, Entitlement>  $entitlements
     */
    public static function driveLinks(Collection $entitlements, string $downloadsUrl): string
    {
        $html = '';
        $needsDownloadsPage = false;
        foreach ($entitlements as $entitlement) {
            $product = $entitlement->product;
            if (! $product) {
                continue;
            }
            $block = '<p style="margin:0 0 4px;font-size:15px;line-height:22px;font-weight:700;color:#1B1356">'.e(t($product->name)).'</p>';
            $meta = [];
            if ($entitlement->download_limit !== null) {
                $meta[] = __('delivery.downloads_left', ['count' => $entitlement->remainingDownloads()]);
            }
            if ($entitlement->expires_at) {
                $meta[] = __('delivery.available_until', ['date' => $entitlement->expires_at->translatedFormat('j F Y')]);
            }
            if ($meta) {
                $block .= '<p style="margin:0 0 8px;font-size:13px;line-height:19px;color:#5E5679">'.e(implode(' · ', $meta)).'</p>';
            }

            $buttons = '';
            if ($reason = $entitlement->blockReason()) {
                $block .= '<p style="margin:6px 0 0;font-size:13px;line-height:19px;color:#5E5679">'.e(__('delivery.blocked.'.$reason)).'</p>';
            } else {
                foreach ($entitlement->files() as $file) {
                    /** @var ProductFile $file */
                    if (filled($file->external_url) && preg_match('#^https?://#i', $file->external_url)) {
                        $isDrive = str_contains($file->external_url, 'google.com');
                        $buttons .= static::inlineButton(($isDrive ? __('mail.open_drive') : __('mail.open_link')).': '.$file->name, $file->external_url);
                        if ($file->isPrivateDrive()) {
                            $buttons .= '<p style="margin:0 0 8px;font-size:12px;line-height:18px;color:#5E5679">'.e(__('delivery.drive_private', ['email' => $entitlement->email])).'</p>';
                        }
                    } else {
                        $needsDownloadsPage = true;
                    }
                }
                foreach ($product->external_delivery ?? [] as $link) {
                    if (! empty($link['url']) && preg_match('#^https?://#i', $link['url'])) {
                        $buttons .= static::inlineButton($link['label'] ?? __('mail.open_link'), $link['url']);
                    }
                }
                if ($note = t($product->purchase_note)) {
                    $buttons .= '<p style="margin:6px 0 0;font-size:13px;line-height:20px;color:#5E5679">'.nl2br(e($note), false).'</p>';
                }
            }
            $html .= '<tr><td style="padding:14px 0;border-bottom:1px solid #E4DCEF">'.$block.$buttons.'</td></tr>';
        }
        if ($html === '') {
            return '';
        }

        $out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;border-top:1px solid #E4DCEF">'.$html.'</table>';
        $out .= static::button(__('delivery.mail.action'), $downloadsUrl, $needsDownloadsPage ? 'primary' : 'secondary', '4px 0 8px');

        return $out.'<p style="margin:0 0 22px;font-size:12px;line-height:18px;color:#5E5679">'.e(__('delivery.mail.link_valid', ['days' => (int) setting('delivery.order_link_days', 30)])).'</p>';
    }

    /** Smaller Drive button that sits in a product row (block-level, so several stack neatly on phones). */
    protected static function inlineButton(string $text, string $url): string
    {
        return '<a href="'.e($url).'" target="_blank" style="display:inline-block;margin:6px 6px 4px 0;padding:9px 14px;border-radius:4px;background:#241A66;border:1px solid #241A66;color:#FFFFFF;font-size:14px;line-height:18px;font-weight:600;text-decoration:none">'.e($text).' &rarr;</a>';
    }

    /** Login box: e-mail as username, the default password (while it is still the password) and the sign-in links. */
    public static function credentials(string $email, ?string $password, string $loginUrl, ?string $setPasswordUrl = null, bool $ownPassword = false): string
    {
        $row = fn (string $label, string $value) => '<tr><td style="padding:4px 12px 4px 0;font-size:13px;line-height:20px;color:#5E5679;white-space:nowrap;vertical-align:top">'.e($label).'</td>'
            .'<td style="padding:4px 0;font-size:15px;line-height:20px;color:#1B1356;font-weight:600;word-break:break-all">'.$value.'</td></tr>';
        // One tap/double-click selects the whole value (e-mail clients cannot run a copy button).
        $copy = fn (string $value, bool $mono = false) => '<span style="display:inline-block;padding:3px 8px;background:#F6F3FB;border:1px dashed #CDBFE0;border-radius:3px;user-select:all;-webkit-user-select:all;-moz-user-select:all'
            .($mono ? ';font-family:Consolas,Menlo,monospace;letter-spacing:.04em' : '').'">'.$value.'</span>';
        $inner = static::label(__('mail.login.title'))
            .'<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 12px">'
            .$row(__('mail.login.username'), $copy(e($email)))
            .($password ? $row(__('mail.login.password'), $copy(e($password), true)) : '')
            .($ownPassword ? $row(__('mail.login.password_label'), e(__('mail.login.own_password'))) : '')
            .'</table>'
            .'<p style="margin:0 0 12px;font-size:13px;line-height:20px;color:#5E5679">'.e(match (true) {
                (bool) $password => __('mail.login.note').' '.__('mail.login.copy_hint'),
                $ownPassword => __('mail.login.note_own'),
                default => __('mail.login.note_no_password'),
            }).'</p>'
            .'<a href="'.e($loginUrl).'" target="_blank" style="display:inline-block;margin:0 8px 6px 0;padding:9px 16px;border-radius:4px;background:#771095;border:1px solid #771095;color:#FFFFFF;font-size:14px;line-height:18px;font-weight:600;text-decoration:none">'.e(__('mail.login.sign_in')).'</a>'
            .($setPasswordUrl ? '<a href="'.e($setPasswordUrl).'" target="_blank" style="display:inline-block;margin:0 0 6px;padding:9px 16px;border-radius:4px;background:#FFFFFF;border:1px solid #CDBFE0;color:#1B1356;font-size:14px;line-height:18px;font-weight:600;text-decoration:none">'.e(__($ownPassword ? 'mail.login.change_password' : 'mail.login.set_password')).'</a>' : '');

        return static::panel($inner, 'creds');
    }

    public static function siteName(): string
    {
        return t(setting('general.site_name')) ?: (string) config('app.name');
    }

    /** Absolute URL of the e-mail logo (small PNG: WebP and SVG do not show in every inbox). */
    public static function logoUrl(): string
    {
        $logo = setting('general.logo') ?: null;
        if ($logo && preg_match('/\.(png|jpe?g|gif)$/i', $logo) && Storage::disk('uploads')->exists($logo)) {
            return Storage::disk('uploads')->url($logo);
        }

        return asset('brand/shebafile-logo-email.png');
    }

    /** Store details for the header/footer, as plain values. */
    public static function brand(): array
    {
        return [
            'name' => static::siteName(),
            'url' => url('/'),
            'host' => (string) parse_url(url('/'), PHP_URL_HOST),
            'logo' => static::logoUrl(),
            'logo_white' => asset('brand/shebafile-logo-email-white.png'),
            'address' => t(setting('general.address')) ?: null,
            'support' => setting('general.support_email') ?: null,
            'phone' => setting('general.support_phone') ?: null,
            'account' => rescue(fn () => route('account.dashboard'), url('/'), false),
            'help' => rescue(fn () => route('help.index'), null, false),
            // Centred link row under the logo (when switched on).
            'menu' => array_filter([
                __('mail.menu.shop') => rescue(fn () => route('shop'), url('/'), false),
                __('mail.menu.tools') => rescue(fn () => route('tools.index'), null, false),
                __('mail.menu.account') => rescue(fn () => route('account.dashboard'), null, false),
                __('mail.menu.help') => rescue(fn () => route('help.index'), null, false),
            ]),
        ];
    }
}
