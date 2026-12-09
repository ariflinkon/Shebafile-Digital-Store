<?php

namespace App\Marketing\Channels;

use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use Illuminate\Support\Facades\Http;

/**
 * Bangladeshi SMS gateways over HTTP. Presets fill the URL; any other provider works
 * with a custom URL using {to}, {message}, {api_key}, {sender_id}.
 */
class SmsChannel implements Channel
{
    public const PRESETS = [
        'bulksmsbd' => 'http://bulksmsbd.net/api/smsapi?api_key={api_key}&type=text&number={to}&senderid={sender_id}&message={message}',
        'smsnetbd' => 'https://api.sms.net.bd/sendsms?api_key={api_key}&msg={message}&to={to}&sender_id={sender_id}',
        'custom' => null,
    ];

    public function available(): bool
    {
        return (bool) setting('marketing.sms_enabled') && filled($this->urlTemplate());
    }

    public function urlTemplate(): ?string
    {
        $provider = setting('marketing.sms_provider', 'bulksmsbd');

        return $provider === 'custom' ? setting('marketing.sms_url') : (self::PRESETS[$provider] ?? null);
    }

    public function send(MarketingMessage $message, MessageTemplate $template, array $content, array $vars): array
    {
        $to = self::number($message->recipient);
        $values = [
            '{to}' => $to,
            '{message}' => $content['body'],
            '{api_key}' => (string) setting('marketing.sms_api_key'),
            '{sender_id}' => (string) setting('marketing.sms_sender_id'),
        ];
        $url = strtr((string) $this->urlTemplate(), array_map('rawurlencode', $values));

        $response = setting('marketing.sms_method', 'GET') === 'POST'
            ? Http::timeout(20)->asForm()->post(strtok($url, '?'), $this->query($url))
            : Http::timeout(20)->get($url);

        $body = $response->body();
        $expected = setting('marketing.sms_success_contains');
        $ok = $response->successful() && (blank($expected) || str_contains($body, (string) $expected));

        return ['ok' => $ok, 'provider_id' => null, 'error' => $ok ? null : mb_substr('HTTP '.$response->status().': '.$body, 0, 480)];
    }

    /** 8801XXXXXXXXX (what Bangladeshi gateways expect). */
    public static function number(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        return str_starts_with($digits, '01') && strlen($digits) === 11 ? '88'.$digits : $digits;
    }

    protected function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }
}
