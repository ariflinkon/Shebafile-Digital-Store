<?php

namespace App\Mail\Transports;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/** Sender.net transactional API v2 (POST /v2/message/send). Key: Sender → Settings → API access tokens. One recipient per call. */
class SenderTransport extends ApiTransport
{
    public const ENDPOINT = 'https://api.sender.net/v2/message/send';

    protected function post(Email $email, SentMessage $message): Response
    {
        // Sender.net only takes attachments as public URLs: e-mails with files go to the next provider.
        if ($email->getAttachments()) {
            throw new TransportException('Sender.net cannot send attachments; trying the next provider.');
        }
        if (count($message->getEnvelope()->getRecipients()) > 1) {
            throw new TransportException('Sender.net sends to one recipient per call; trying the next provider.');
        }
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();
        $to = $email->getTo()[0];

        $payload = array_filter([
            'from' => ['email' => $from->getAddress(), 'name' => $from->getName() ?: $from->getAddress()],
            'to' => array_filter(['email' => $to->getAddress(), 'name' => $to->getName()]),
            'subject' => (string) $email->getSubject(),
            'html' => $email->getHtmlBody() ?: null,
            'text' => $email->getTextBody() ?: null,
            'headers' => $this->customHeaders($email) ?: null,
        ], fn ($v) => $v !== null);

        return Http::timeout(20)->acceptJson()->withToken($this->key)->post(self::ENDPOINT, $payload);
    }

    protected function messageId(Response $response): ?string
    {
        return $response->json('emailId');
    }

    public function __toString(): string
    {
        return 'sender+api://api.sender.net';
    }
}
