<?php

namespace App\Mail\Transports;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/** Brevo (Sendinblue) transactional e-mail API v3. Key: Brevo → SMTP & API → API keys. */
class BrevoTransport extends ApiTransport
{
    public const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    protected function post(Email $email, SentMessage $message): Response
    {
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();
        $replyTo = $email->getReplyTo()[0] ?? null;

        $payload = array_filter([
            'sender' => array_filter(['email' => $from->getAddress(), 'name' => $from->getName()]),
            'to' => $this->addresses($email->getTo()),
            'cc' => $this->addresses($email->getCc()) ?: null,
            'bcc' => $this->addresses($email->getBcc()) ?: null,
            'replyTo' => $replyTo ? array_filter(['email' => $replyTo->getAddress(), 'name' => $replyTo->getName()]) : null,
            'subject' => (string) $email->getSubject(),
            'htmlContent' => $email->getHtmlBody() ?: null,
            'textContent' => $email->getTextBody() ?: null,
            'headers' => $this->customHeaders($email) ?: null,
            'attachment' => array_map(fn ($a) => ['content' => $a['content'], 'name' => $a['name']], $this->attachments($email)) ?: null,
        ], fn ($v) => $v !== null);

        return Http::timeout(20)->acceptJson()->withHeaders(['api-key' => $this->key])->post(self::ENDPOINT, $payload);
    }

    protected function messageId(Response $response): ?string
    {
        return $response->json('messageId');
    }

    public function __toString(): string
    {
        return 'brevo+api://api.brevo.com';
    }
}
