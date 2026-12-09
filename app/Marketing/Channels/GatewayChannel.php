<?php

namespace App\Marketing\Channels;

use App\Marketing\Links;
use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use App\Services\Outreach\SmsGateway;

/**
 * SMS and WhatsApp through the store's own gateway: the message goes to the outbox, and the owner's Android phone
 * (SIM) or WhatsApp server sends it. No third-party provider. Delivery / read / failure come back as reports.
 */
class GatewayChannel implements Channel
{
    public function __construct(protected string $channel, protected SmsGateway $gateway) {}

    public function available(): bool
    {
        return $this->gateway->enabled($this->channel);
    }

    public function send(MarketingMessage $message, MessageTemplate $template, array $content, array $vars): array
    {
        $body = Links::shortenTextLinks((string) $content['body'], $message);
        $queued = $this->gateway->queue($message->recipient, $body, 'marketing', [
            'channel' => $this->channel, 'related' => $message, 'user' => $message->user_id,
        ]);

        return $queued
            ? ['ok' => true, 'provider_id' => $queued->uuid]
            : ['ok' => false, 'error' => 'Not queued: wrong number, opted out (STOP) or channel switched off'];
    }
}
