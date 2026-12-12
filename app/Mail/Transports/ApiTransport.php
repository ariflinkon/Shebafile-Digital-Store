<?php

namespace App\Mail\Transports;

use Illuminate\Http\Client\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

/** Shared parts of the HTTP e-mail APIs (Brevo, Sender.net, Mailjet, Mailtrap, Resend): addresses, custom headers, attachments. */
abstract class ApiTransport extends AbstractTransport
{
    /** Headers the APIs build themselves; anything else (List-Unsubscribe, X-…) is passed on. */
    protected const OWN_HEADERS = ['from', 'to', 'cc', 'bcc', 'subject', 'reply-to', 'sender', 'date', 'message-id', 'mime-version', 'content-type', 'content-transfer-encoding', 'return-path'];

    public function __construct(protected string $key)
    {
        parent::__construct();
    }

    abstract protected function post(Email $email, SentMessage $message): Response;

    abstract protected function messageId(Response $response): ?string;

    protected function doSend(SentMessage $message): void
    {
        if ($this->key === '') {
            throw new TransportException(static::class.': no API key set (Admin → Settings → E-mail).');
        }
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $response = $this->post($email, $message);
        if (! $response->successful()) {
            throw new TransportException(sprintf('%s answered HTTP %d: %s', $this, $response->status(), mb_substr($response->body(), 0, 300)));
        }
        if ($id = $this->messageId($response)) {
            $message->setMessageId($id);
        }
    }

    /** @return list<array{email: string, name?: string}> */
    protected function addresses(array $addresses): array
    {
        return array_map(fn (Address $a) => array_filter(['email' => $a->getAddress(), 'name' => $a->getName()]), $addresses);
    }

    /** @return array<string, string> */
    protected function customHeaders(Email $email): array
    {
        $out = [];
        foreach ($email->getHeaders()->all() as $header) {
            if (! in_array(strtolower($header->getName()), self::OWN_HEADERS, true)) {
                $out[$header->getName()] = $header->getBodyAsString();
            }
        }

        return $out;
    }

    /** @return list<array{content: string, name: string, type: string, inline: bool, cid: ?string}> */
    protected function attachments(Email $email): array
    {
        $out = [];
        foreach ($email->getAttachments() as $part) {
            $headers = $part->getPreparedHeaders();
            $out[] = [
                'content' => base64_encode($part->getBody()),
                'name' => (string) ($headers->getHeaderParameter('Content-Disposition', 'filename') ?? $part->getName() ?? 'attachment'),
                'type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'inline' => $headers->getHeaderBody('Content-Disposition') === 'inline',
                'cid' => $part->hasContentId() ? $part->getContentId() : null,
            ];
        }

        return $out;
    }
}
