<?php

namespace App\Services\Mail;

use App\Models\EmailTemplate;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Staff templates for the store's own e-mails (Admin → Messaging → Order & account e-mails).
 *
 * Two modes per e-mail:
 *  - Text: change subject / greeting / opening / closing; file lists, buttons and links stay as the site builds them.
 *  - Custom HTML: the whole body is staff HTML (compiled once on save, see EmailHtml) with {placeholders}; sending
 *    only fills the placeholders and wraps it in the branded layout.
 */
class EmailTemplates
{
    /** Placeholders every e-mail understands. */
    public const GLOBALS = ['customer_name', 'customer_email', 'site_name', 'site_logo', 'site_url', 'site_address', 'support_email', 'login_url', 'year', 'content', 'action_button', 'action_url', 'action_text'];

    protected const ORDER = ['order_number', 'order_total', 'order_date', 'product_list'];

    /** key => [label, placeholders of that e-mail (besides GLOBALS)] */
    public const KEYS = [
        'order_delivery' => ['Order confirmation & delivery (files ready)', [...self::ORDER, 'drive_links', 'downloads_url', 'downloads_button', 'login_email', 'default_password', 'set_password_url', 'credentials_box', 'name', 'number', 'site']],
        'order_cancelled' => ['Order cancelled', [...self::ORDER, 'shop_url', 'name', 'number', 'site']],
        'order_failed' => ['Order / payment failed', [...self::ORDER, 'retry_url', 'retry_button', 'name', 'number', 'site']],
        'new_order_alert' => ['Admin: new order alert', [...self::ORDER, 'customer_phone', 'payment_method', 'admin_order_url', 'number', 'site']],
        'product_updated' => ['Product update available', ['name', 'product', 'site']],
        'gift_card_issued' => ['Gift card', ['name', 'site']],
        'waitlist_available' => ['Waitlist: product is live', ['name', 'product', 'site']],
        'question_answered' => ['Question answered', ['name', 'product', 'site']],
        'ticket_received' => ['Support ticket received', ['name', 'number', 'site']],
        'ticket_replied' => ['Support ticket reply', ['name', 'number', 'site']],
        'affiliate_approved' => ['Affiliate approved', ['name', 'site']],
        'affiliate_paid' => ['Affiliate payout sent', ['name', 'site']],
        'confirm_subscription' => ['Confirm newsletter subscription', ['name', 'site']],
        'reset_password_notification' => ['Password reset', ['name', 'site']],
        'verify_email_notification' => ['Verify e-mail address', ['name', 'site']],
    ];

    /** Placeholders whose values are HTML blocks (inserted as they are); everything else is escaped text. */
    public const BLOCKS = ['product_list', 'drive_links', 'downloads_button', 'credentials_box', 'retry_button', 'content', 'action_button'];

    public static function keyFor(object $notification): string
    {
        return Str::snake(class_basename($notification));
    }

    /** @return list<string> */
    public static function placeholders(?string $key): array
    {
        return array_values(array_unique([...self::GLOBALS, ...(self::KEYS[$key][1] ?? ['name', 'site'])]));
    }

    /**
     * Apply the staff template to the message. Text mode changes the message in place and returns null;
     * custom HTML mode returns the finished HTML of the whole e-mail.
     */
    public static function apply(MailMessage $mail, object $notification, object $notifiable): ?string
    {
        $key = static::keyFor($notification);
        if (! isset(self::KEYS[$key]) || ! ($template = EmailTemplate::active($key))) {
            return null;
        }

        [$text, $blocks] = static::variables($notification, $notifiable);
        $fill = function ($field) use ($text): ?string {
            $value = trim(t($field));

            return $value === '' ? null : strtr($value, collect($text)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
        };

        if ($subject = $fill($template['subject'] ?? null)) {
            $mail->subject($subject);
        }
        foreach (['style', 'align', 'theme'] as $option) {
            if (filled($template[$option] ?? null)) {
                $mail->viewData[$option] = $template[$option];
            }
        }
        if ($preheader = $fill($template['preheader'] ?? null)) {
            $mail->viewData['preheader'] = $preheader;
        }

        $compiled = ! empty($template['html_mode']) ? trim(t($template['compiled'] ?? null)) : '';
        if ($compiled !== '') {
            // Any e-mail can reuse what the site built: {content} (the whole built-in body) and its button.
            $text += ['action_url' => (string) $mail->actionUrl, 'action_text' => (string) $mail->actionText];
            $blocks += ['content' => BrandedMail::body($mail), 'action_button' => BrandedMail::actionButton($mail)];
            $html = EmailHtml::fill($compiled, $text, $blocks);

            return EmailHtml::isDocument($html) ? $html : BrandedMail::wrap($html, $mail->viewData['preheader'] ?? null, $mail->subject, $template['style'] ?? null, $template['align'] ?? null, $template['theme'] ?? null);
        }

        if ($greeting = $fill($template['greeting'] ?? null)) {
            $mail->greeting($greeting);
        }
        if ($intro = $fill($template['intro'] ?? null)) {
            $mail->introLines = [...static::paragraphs($intro), ...array_slice($mail->introLines, 1)];
        }
        if ($outro = $fill($template['outro'] ?? null)) {
            $mail->outroLines = [...$mail->outroLines, ...static::paragraphs($outro)];
        }

        return null;
    }

    /**
     * Values for the placeholders: [text values, HTML blocks]. Notifications add their own with templateVars()
     * (text) and templateBlocks() (HTML).
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    public static function variables(?object $notification, ?object $notifiable): array
    {
        $brand = BrandedMail::brand();
        $name = $notifiable->name ?? null;
        $text = [
            'site_name' => $brand['name'],
            'site' => $brand['name'],
            'site_logo' => $brand['logo'],
            'site_url' => $brand['url'],
            'site_address' => (string) $brand['address'],
            'support_email' => (string) $brand['support'],
            'login_url' => rescue(fn () => route('login'), url('/'), false),
            'year' => now()->format('Y'),
            'customer_name' => $name ?: __('there'),
            'name' => $name ?: __('there'),
            'customer_email' => (string) ($notifiable->email ?? ''),
        ];
        $text = array_merge($text, array_map('strval', $notification && method_exists($notification, 'templateVars') ? $notification->templateVars() : []));
        $blocks = $notification && method_exists($notification, 'templateBlocks') ? array_map('strval', $notification->templateBlocks()) : [];

        return [$text, $blocks];
    }

    /** Sample values for the admin preview. */
    public static function sampleVariables(): array
    {
        [$text] = static::variables(null, null);
        $text = array_merge($text, [
            'customer_name' => 'Rahim Uddin', 'name' => 'Rahim Uddin', 'customer_email' => 'rahim@example.com',
            'order_number' => 'SF100245', 'number' => 'SF100245', 'order_total' => '৳ 1,450', 'order_date' => now()->format('j M Y'),
            'downloads_url' => url('/'), 'set_password_url' => url('/'), 'retry_url' => url('/'), 'shop_url' => url('/'),
            'admin_order_url' => url('/'), 'login_email' => 'rahim@example.com', 'default_password' => 'Sheba482913',
            'product' => 'Business Plan Template Pack', 'customer_phone' => '017****8901', 'payment_method' => 'EPS',
        ]);
        $row = fn ($n, $p) => '<tr><td style="padding:10px 0;border-bottom:1px solid #E4DCEF;font-size:14px;color:#1B1356">'.$n.'</td><td align="right" style="padding:10px 0;border-bottom:1px solid #E4DCEF;font-size:14px;color:#1B1356">'.$p.'</td></tr>';
        $blocks = [
            'product_list' => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px">'.$row('Business Plan Template Pack', '৳ 950').$row('Excel Invoice Kit', '৳ 500').'</table>',
            'drive_links' => '<p style="margin:0 0 6px;font-weight:700">Business Plan Template Pack</p>'.BrandedMail::button(__('mail.open_drive'), 'https://drive.google.com/', 'drive', '0 0 14px'),
            'downloads_button' => BrandedMail::button(__('delivery.mail.action'), url('/')),
            'credentials_box' => BrandedMail::credentials('rahim@example.com', 'Sheba482913', url('/'), url('/')),
            'retry_button' => BrandedMail::button(__('mail.failed.action'), url('/')),
        ];

        return [$text, $blocks];
    }

    protected static function paragraphs(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split("/\R{2,}/", $text))));
    }
}
