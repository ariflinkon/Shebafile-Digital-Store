<?php

namespace App\Marketing\Channels;

use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business (Meta Cloud API). Marketing messages must use a template approved
 * in WhatsApp Manager; our variables fill its {{1}}, {{2}} … in order.
 */
class WhatsAppChannel implements Channel
{
    public function available(): bool
    {
        return (bool) setting('marketing.whatsapp_enabled') && filled(setting('marketing.whatsapp_phone_number_id')) && filled(setting('marketing.whatsapp_token'));
    }

    public function send(MarketingMessage $message, MessageTemplate $template, array $content, array $vars): array
    {
        $parameters = array_map(fn ($key) => ['type' => 'text', 'text' => (string) ($vars[$key] ?? '-') ?: '-'], (array) $template->wa_variables);

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => SmsChannel::number($message->recipient),
            'type' => 'template',
            'template' => array_filter([
                'name' => $template->wa_template,
                'language' => ['code' => $template->wa_language ?: 'bn'],
                'components' => $parameters ? [['type' => 'body', 'parameters' => $parameters]] : null,
            ]),
        ];

        $response = Http::timeout(20)->withToken((string) setting('marketing.whatsapp_token'))->acceptJson()
            ->post(sprintf('https://graph.facebook.com/%s/%s/messages', setting('marketing.whatsapp_graph_version', 'v26.0'), setting('marketing.whatsapp_phone_number_id')), $payload);

        $ok = $response->successful() && filled($response->json('messages.0.id'));

        return [
            'ok' => $ok,
            'provider_id' => $response->json('messages.0.id'),
            'error' => $ok ? null : mb_substr((string) ($response->json('error.message') ?? $response->body()), 0, 480),
        ];
    }
}
