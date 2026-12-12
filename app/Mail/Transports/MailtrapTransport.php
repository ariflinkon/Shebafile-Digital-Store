<?php

namespace App\Mail\Transports;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/** Mailtrap Email Sending API (transactional stream). Token: Mailtrap → Sending Domains → Integration → API. */
class MailtrapTransport extends ApiTransport
{
    public const ENDPOINT = 'https://send.api.mailtrap.io/api/send';

    protected function post(Email $email, SentMessage $message): Response
    {
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();
        $replyTo = $email->getReplyTo()[0] ?? null;

        $payload = array_filter([
            'from' => array_filter(['email' => $from->getAddress(), 'name' => $from->getName()]),
            'to' => $this->addresses($email->getTo()),
            'cc' => $this->addresses($email->getCc()) ?: null,
            'bcc' => $this->addresses($email->getBcc()) ?: null,
            'reply_to' => $replyTo ? array_filter(['email' => $replyTo->getAddress(), 'name' => $replyTo->getName()]) : null,
            'subject' => (string) $email->getSubject(),
            'text' => $email->getTextBody() ?: null,
            'html' => $email->getHtmlBody() ?: null,
            'headers' => $this->customHeaders($email) ?: null,
            'attachments' => array_map(fn ($a) => array_filter([
                'content' => $a['content'], 'filename' => $a['name'], 'type' => $a['type'],
                'disposition' => $a['inline'] ? 'inline' : 'attachment', 'content_id' => $a['cid'],
            ]), $this->attachments($email)) ?: null,
        ], fn ($v) => $v !== null);

        return Http::timeout(20)->acceptJson()->withToken($this->key)->post(self::ENDPOINT, $payload);
    }

    protected function messageId(Response $response): ?string
    {
        return $response->json('message_ids.0');
    }

    public function __toString(): string
    {
        return 'mailtrap+api://send.api.mailtrap.io';
    }
}
