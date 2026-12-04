<?php

namespace App\Mail\Transports;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/** SendLayer e-mail API v1. Key: SendLayer → Settings → API keys. The From address must be on your verified domain. */
class SendLayerTransport extends ApiTransport
{
    public const ENDPOINT = 'https://console.sendlayer.com/api/v1/email';

    protected function post(Email $email, SentMessage $message): Response
    {
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();
        $html = $email->getHtmlBody();

        $payload = array_filter([
            'From' => array_filter(['email' => $from->getAddress(), 'name' => $from->getName()]),
            'To' => $this->addresses($email->getTo()),
            'CC' => $this->addresses($email->getCc()) ?: null,
            'BCC' => $this->addresses($email->getBcc()) ?: null,
            'ReplyTo' => $this->addresses($email->getReplyTo()) ?: null,
            'Subject' => (string) $email->getSubject(),
            'ContentType' => $html ? 'HTML' : 'Text',
            'HTMLContent' => $html ?: null,
            'PlainContent' => $email->getTextBody() ?: null,
            'Headers' => $this->customHeaders($email) ?: null,
            'Attachments' => array_map(fn ($a) => [
                'Content' => $a['content'], 'Type' => $a['type'], 'Filename' => $a['name'], 'Disposition' => $a['inline'] ? 'inline' : 'attachment',
            ], $this->attachments($email)) ?: null,
        ], fn ($v) => $v !== null);

        return Http::timeout(20)->acceptJson()->withToken($this->key)->post(self::ENDPOINT, $payload);
    }

    protected function messageId(Response $response): ?string
    {
        return $response->json('MessageID');
    }

    public function __toString(): string
    {
        return 'sendlayer+api://console.sendlayer.com';
    }
}
