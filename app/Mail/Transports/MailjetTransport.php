<?php

namespace App\Mail\Transports;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/** Mailjet Send API v3.1. API key + secret key: Mailjet → Account settings → API key management. */
class MailjetTransport extends ApiTransport
{
    public const ENDPOINT = 'https://api.mailjet.com/v3.1/send';

    public function __construct(string $key, protected string $secret = '')
    {
        parent::__construct($key);
    }

    protected function post(Email $email, SentMessage $message): Response
    {
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();
        $replyTo = $email->getReplyTo()[0] ?? null;
        $map = fn (array $list) => array_map(fn ($a) => array_filter(['Email' => $a['email'], 'Name' => $a['name'] ?? null]), $list);

        $payload = ['Messages' => [array_filter([
            'From' => array_filter(['Email' => $from->getAddress(), 'Name' => $from->getName()]),
            'To' => $map($this->addresses($email->getTo())),
            'Cc' => $map($this->addresses($email->getCc())) ?: null,
            'Bcc' => $map($this->addresses($email->getBcc())) ?: null,
            'ReplyTo' => $replyTo ? array_filter(['Email' => $replyTo->getAddress(), 'Name' => $replyTo->getName()]) : null,
            'Subject' => (string) $email->getSubject(),
            'TextPart' => $email->getTextBody() ?: null,
            'HTMLPart' => $email->getHtmlBody() ?: null,
            'Headers' => $this->customHeaders($email) ?: null,
            'Attachments' => array_map(fn ($a) => ['ContentType' => $a['type'], 'Filename' => $a['name'], 'Base64Content' => $a['content']], $this->attachments($email)) ?: null,
        ], fn ($v) => $v !== null)]];

        $response = Http::timeout(20)->acceptJson()->withBasicAuth($this->key, $this->secret)->post(self::ENDPOINT, $payload);
        if ($response->successful() && $response->json('Messages.0.Status') === 'error') {
            throw new TransportException('Mailjet refused the message: '.mb_substr(json_encode($response->json('Messages.0.Errors')), 0, 300));
        }

        return $response;
    }

    protected function messageId(Response $response): ?string
    {
        return (string) $response->json('Messages.0.To.0.MessageID') ?: null;
    }

    public function __toString(): string
    {
        return 'mailjet+api://api.mailjet.com';
    }
}
