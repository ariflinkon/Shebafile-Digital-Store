<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Marketing message template with {variables}, in Bangla and English. */
class MessageTemplate extends Model
{
    public const CHANNELS = ['email', 'sms', 'whatsapp'];

    /** Variables that can be used in any template. */
    public const VARIABLES = ['name', 'first_name', 'email', 'phone', 'site', 'site_url', 'coupon', 'product', 'product_url',
        'order_number', 'order_total', 'pay_url', 'cart_url', 'downloads_url', 'review_url', 'expires_on', 'unsubscribe_url',
        'order_url', 'login_email', 'default_password'];

    protected $fillable = ['name', 'channel', 'subject', 'body', 'wa_template', 'wa_language', 'wa_variables'];

    protected function casts(): array
    {
        return ['subject' => 'array', 'body' => 'array', 'wa_variables' => 'array'];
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
