<?php

namespace App\Models;

use App\Marketing\MarketingEmailHtml;
use App\Services\Mail\EmailHtml;
use Illuminate\Database\Eloquent\Model;

/**
 * Marketing message template with {variables}, in Bangla and English. E-mails use the branded layouts: Markdown
 * text or a custom HTML body, made inbox-ready once on save into `compiled` (see MarketingEmailHtml).
 */
class MessageTemplate extends Model
{
    public const CHANNELS = ['email', 'sms', 'whatsapp'];

    /** Variables that can be used in any template. */
    public const VARIABLES = ['name', 'first_name', 'email', 'phone', 'site', 'site_url', 'coupon', 'product', 'product_url',
        'order_number', 'order_total', 'pay_url', 'cart_url', 'downloads_url', 'review_url', 'expires_on', 'unsubscribe_url',
        'order_url', 'login_email', 'default_password', 'set_password_url'];

    /** HTML blocks for e-mails. */
    public const BLOCKS = ['login_box'];

    protected $fillable = ['name', 'channel', 'style', 'align', 'theme', 'html_mode', 'subject', 'preheader', 'body', 'html', 'compiled', 'size',
        'wa_template', 'wa_language', 'wa_variables'];

    protected $attributes = ['html_mode' => false, 'size' => 0];

    protected function casts(): array
    {
        return ['subject' => 'array', 'preheader' => 'array', 'body' => 'array', 'html' => 'array', 'compiled' => 'array',
            'wa_variables' => 'array', 'html_mode' => 'boolean', 'size' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (MessageTemplate $template) {
            if ($template->channel !== 'email') {
                $template->compiled = null;
                $template->size = 0;

                return;
            }
            $source = $template->html_mode ? (array) $template->html : (array) $template->body;
            $template->compiled = collect($source)->filter(fn ($v) => filled($v))
                ->map(fn ($v, $locale) => MarketingEmailHtml::compile($template, (string) $locale))->filter()->all() ?: null;
            $template->size = (int) collect((array) $template->compiled)->map(fn ($html) => EmailHtml::bytes($html))->max();
            // Custom HTML: the text copy (search, list preview) is made from it.
            if ($template->html_mode && $template->compiled) {
                $template->body = collect($template->compiled)->map(fn ($html) => mb_substr(EmailHtml::toText($html), 0, 5000))->all();
            }
        });
    }

    /** Fill {variables}; unknown ones are left out. */
    public static function fillVariables(?string $text, array $vars): string
    {
        return (string) preg_replace_callback('/\{\s*([a-z_]+)\s*\}/', fn ($m) => (string) ($vars[$m[1]] ?? ''), (string) $text);
    }

    /** @return array{subject: ?string, body: string} */
    public function render(array $vars, ?string $locale = null): array
    {
        return [
            'subject' => $this->subject ? self::fillVariables(t($this->subject, $locale), $vars) : null,
            'body' => self::fillVariables(t($this->body, $locale), $vars),
        ];
    }
}
