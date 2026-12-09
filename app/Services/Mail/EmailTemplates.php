<?php

namespace App\Services\Mail;

use App\Models\EmailTemplate;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Lets staff change the words of the store's e-mails (Admin → Channels → E-mail templates) without touching the
 * parts the site fills in itself: file lists, license keys, buttons and links stay as they are.
 */
class EmailTemplates
{
    /** key => [label, placeholders] */
    public const KEYS = [
        'order_delivery' => ['Order delivery (files ready)', ['name', 'number', 'site']],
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

    public static function keyFor(object $notification): string
    {
        return Str::snake(class_basename($notification));
    }

    public static function apply(MailMessage $mail, object $notification, object $notifiable): MailMessage
    {
        $key = static::keyFor($notification);
        if (! isset(self::KEYS[$key]) || ! ($template = EmailTemplate::active($key))) {
            return $mail;
        }

        $vars = ['site' => t(setting('general.site_name')), 'name' => $notifiable->name ?? __('there')]
            + (method_exists($notification, 'templateVars') ? $notification->templateVars() : []);
        $fill = function ($field) use ($vars): ?string {
            $text = trim(t($field));

            return $text === '' ? null : strtr($text, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
        };

        if ($subject = $fill($template['subject'] ?? null)) {
            $mail->subject($subject);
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

        return $mail;
    }

    protected static function paragraphs(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split("/\R{2,}/", $text))));
    }
}
