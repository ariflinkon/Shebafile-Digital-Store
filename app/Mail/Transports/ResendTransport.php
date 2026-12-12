<?php

namespace App\Mail\Transports;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Resend e-mail API (POST /emails). Key: Resend → API Keys. The From domain must be verified in Resend. */
class ResendTransport extends ApiTransport
{
    public const ENDPOINT = 'https://api.resend.com/emails';

    protected function post(Email $email, SentMessage $message): Response
    {
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();
        $list = fn (array $addresses) => array_map(fn (Address $a) => $a->toString(), $addresses);

        $payload = array_filter([
            'from' => $from->toString(),
            'to' => $list($email->getTo()),
            'cc' => $list($email->getCc()) ?: null,
            'bcc' => $list($email->getBcc()) ?: null,
            'reply_to' => $list($email->getReplyTo()) ?: null,
            'subject' => (string) $email->getSubject(),
            'html' => $email->getHtmlBody() ?: null,
            'text' => $email->getTextBody() ?: null,
            'headers' => $this->customHeaders($email) ?: null,
            'attachments' => array_map(fn ($a) => array_filter(['content' => $a['content'], 'filename' => $a['name'], 'content_id' => $a['cid']]), $this->attachments($email)) ?: null,
        ], fn ($v) => $v !== null);

        return Http::timeout(20)->acceptJson()->withToken($this->key)->post(self::ENDPOINT, $payload);
    }

    protected function messageId(Response $response): ?string
    {
        return $response->json('id');
    }

    public function __toString(): string
    {
        return 'resend+api://api.resend.com';
    }
}
