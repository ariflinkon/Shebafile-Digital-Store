<?php

namespace App\Mail\Transports;

use App\Services\Mail\EmailProviders;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Throwable;

/**
 * Sends through the first e-mail API provider (admin's priority order) that is under its daily, monthly and
 * contact limits; on a quota or API error it moves on to the next provider.
 */
class ProviderChainTransport extends AbstractTransport
{
    /** The provider that sent the last message in this process (shown in the e-mail log). */
    public static ?string $lastProvider = null;

    protected function doSend(SentMessage $message): void
    {
        $recipients = array_values(array_unique(array_map(fn ($a) => strtolower($a->getAddress()), $message->getEnvelope()->getRecipients())));
        $errors = [];

        foreach (EmailProviders::chain() as $provider) {
            if ($why = EmailProviders::blocker($provider, $recipients)) {
                $errors[] = $provider['label'].': '.$why;

                continue;
            }
            try {
                $sent = EmailProviders::transport($provider['key'])->send($message->getOriginalMessage(), $message->getEnvelope());
                if ($sent && $sent->getMessageId()) {
                    $message->setMessageId($sent->getMessageId());
                }
                EmailProviders::recordSent($provider['key'], $recipients);
                self::$lastProvider = $provider['key'];

                return;
            } catch (Throwable $e) {
                EmailProviders::recordFailure($provider['key']);
                if (EmailProviders::looksLikeQuotaError($e->getMessage())) {
                    EmailProviders::pause($provider['key']);
                }
                $errors[] = $provider['label'].': '.mb_substr($e->getMessage(), 0, 200);
            }
        }

        throw new TransportException('No e-mail provider could send this message ('.($errors ? implode(' | ', $errors) : 'none is switched on with an API key').').');
    }

    public function __toString(): string
    {
        return 'providers://failover';
    }
}
