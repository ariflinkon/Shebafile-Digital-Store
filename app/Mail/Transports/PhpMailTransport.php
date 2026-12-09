<?php

namespace App\Mail\Transports;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

/**
 * PHP's mail() function, the way WordPress sends by default: the website's own server delivers the e-mail.
 * Works on Hostinger, where proc_open (needed by the sendmail transport) is switched off. The envelope sender
 * (-f) is set to the From address so SPF lines up and replies / bounces come back to your mailbox.
 */
class PhpMailTransport extends AbstractTransport
{
    /** @var callable(string, string, string, string, string): bool */
    protected $mailer;

    public function __construct(?callable $mailer = null)
    {
        parent::__construct();
        $this->mailer = $mailer ?? 'mail';
    }

    protected function doSend(SentMessage $message): void
    {
        [$head, $body] = array_pad(explode("\r\n\r\n", $message->toString(), 2), 2, '');

        // Unfold the header block, then take To and Subject out: mail() writes those two itself.
        $headers = preg_split("/\r\n(?![ \t])/", $head);
        $to = $subject = '';
        $rest = [];
        foreach ($headers as $line) {
            $name = strtolower(strstr($line, ':', true) ?: '');
            $value = trim((string) substr($line, strlen($name) + 1));
            if ($name === 'to') {
                $to = preg_replace("/\r\n[ \t]+/", ' ', $value);
            } elseif ($name === 'subject') {
                $subject = preg_replace("/\r\n[ \t]+/", ' ', $value);
            } elseif ($name !== 'bcc') {
                $rest[] = $line;
            }
        }
        // Bcc is left out of the prepared headers; sendmail (behind mail()) reads it from a Bcc header and strips it.
        $original = $message->getOriginalMessage();
        if ($original instanceof Email && $original->getBcc()) {
            $rest[] = 'Bcc: '.implode(', ', array_map(fn ($a) => $a->getAddress(), $original->getBcc()));
        }
        $envelopeTo = implode(', ', array_map(fn ($a) => $a->getAddress(), $message->getEnvelope()->getRecipients()));
        $sender = $message->getEnvelope()->getSender()->getAddress();
        $params = preg_match('/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+$/', $sender) ? '-f'.$sender : '';

        if (! ($this->mailer)($to ?: $envelopeTo, $subject, $body, implode("\r\n", $rest), $params)) {
            $error = error_get_last()['message'] ?? 'mail() returned false';
            throw new TransportException('PHP mail() could not send the e-mail: '.$error);
        }
    }

    public function __toString(): string
    {
        return 'php://mail';
    }
}
