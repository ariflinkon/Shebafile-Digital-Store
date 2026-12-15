<?php

namespace App\Marketing;

use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use App\Services\Mail\BrandedMail;
use App\Services\Mail\EmailHtml;
use Illuminate\Mail\Markdown;

/**
 * Marketing e-mails (campaigns, automations, tests) in the same branded layouts as the store's own e-mails.
 * The body is made inbox-ready once when the template is saved: Markdown text (a line holding only a link
 * placeholder such as {cart_url} becomes a button) or a custom HTML body. Sending only fills the placeholders.
 */
class MarketingEmailHtml
{
    /** Link placeholders that get a labelled button or link instead of a bare URL. */
    public const LINKS = ['cart_url', 'pay_url', 'order_url', 'downloads_url', 'review_url', 'product_url', 'site_url', 'set_password_url', 'unsubscribe_url'];

    /** Inbox-ready body of one language, from the template's Markdown text or its custom HTML. */
    public static function compile(MessageTemplate $template, string $locale): string
    {
        return $template->html_mode
            ? EmailHtml::prepare(t($template->html, $locale))
            : static::fromMarkdown(t($template->body, $locale), $locale);
    }

    /** Markdown text to inlined HTML; link placeholders on a line of their own become buttons. */
    public static function fromMarkdown(?string $markdown, string $locale): string
    {
        $markdown = trim((string) $markdown);
        if ($markdown === '') {
            return '';
        }
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            $html = (string) Markdown::parse($markdown);
            // [text]({pay_url}): the Markdown parser percent-encodes the braces.
            $html = (string) preg_replace('/%7B\s*([a-z_]+)\s*%7D/i', '{$1}', $html);
            $html = (string) preg_replace_callback('/<p>\s*\{\s*([a-z_]+_url)\s*\}\s*<\/p>/', fn ($m) => $m[1] === 'unsubscribe_url'
                ? '<p class="sf-small"><a class="sf-link" href="{unsubscribe_url}">'.e(static::label('unsubscribe_url')).'</a></p>'
                : '<p><a class="sf-btn" href="{'.$m[1].'}">'.e(static::label($m[1])).'</a></p>', $html);
            // Any other bare link placeholder in the text: a short labelled link.
            $html = (string) preg_replace_callback('/(?<![="])\{\s*([a-z_]+_url)\s*\}(?!")/', fn ($m) => '<a class="sf-link" href="{'.$m[1].'}">'.e(static::label($m[1])).'</a>', $html);

            return EmailHtml::compile($html);
        } finally {
            app()->setLocale($previous);
        }
    }

    public static function label(string $placeholder): string
    {
        $key = 'marketing.email_link.'.$placeholder;

        return __($key) === $key ? __('marketing.email_link.default') : __($key);
    }

    /** HTML placeholders: {login_box} (e-mail + default password + sign-in) when the message is about an order. */
    public static function blocks(array $vars): array
    {
        if (blank($vars['login_email'] ?? null)) {
            return ['login_box' => ''];
        }

        return ['login_box' => BrandedMail::credentials((string) $vars['login_email'], ($vars['default_password'] ?? null) ?: null,
            route('login'), ($vars['set_password_url'] ?? null) ?: null, (bool) ($vars['own_password'] ?? false))];
    }

    /** The whole e-mail: branded layout (unless the template is a full document), tracked links, unsubscribe and open pixel. */
    public static function render(MessageTemplate $template, array $vars, ?string $subject, ?MarketingMessage $message = null, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $compiled = trim(t($template->compiled, $locale));
        if ($compiled === '') {
            $compiled = static::compile($template, $locale);
        }
        $text = collect($vars)->except('own_password')->map(fn ($v) => (string) $v)->all();
        $body = EmailHtml::fill($compiled, $text, static::blocks($vars));
        if ($message) {
            $body = Links::trackClicks($body, $message);
        }
        $preheader = filled($template->preheader) ? trim(MessageTemplate::fillVariables(t($template->preheader, $locale), $text)) : null;
        $html = EmailHtml::isDocument($body) ? $body
            : BrandedMail::wrap($body, $preheader ?: null, $subject, $template->style, $template->align, $template->theme);

        $unsubscribe = $vars['unsubscribe_url'] ?? null;
        $tail = ($unsubscribe ? '<p style="margin:0;padding:0 16px 28px;text-align:center;font-family:Arial,sans-serif;font-size:12px;line-height:18px;color:#8A82A6">'
                .'<a href="'.e($unsubscribe).'" style="color:#8A82A6;text-decoration:underline">'.e(__('marketing.unsubscribe')).'</a></p>' : '')
            .($message?->token ? '<img src="'.e(route('marketing.open', $message->token)).'" width="1" height="1" alt="" style="display:block;border:0">' : '');

        return $tail === '' ? $html : (str_contains($html, '</body>') ? str_replace('</body>', $tail.'</body>', $html) : $html.$tail);
    }
}
