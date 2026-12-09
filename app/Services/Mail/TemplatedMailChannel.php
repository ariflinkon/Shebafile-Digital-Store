<?php

namespace App\Services\Mail;

use App\Models\EmailLog;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The normal mail channel, plus staff wording from E-mail templates and a line in the e-mail log when sending fails. */
class TemplatedMailChannel extends MailChannel
{
    protected ?Notification $sending = null;

    protected mixed $recipient = null;

    public function send($notifiable, Notification $notification)
    {
        $this->sending = $notification;
        $this->recipient = $notifiable;

        try {
            return parent::send($notifiable, $notification);
        } catch (\Throwable $e) {
            $to = $notifiable->routeNotificationFor('mail', $notification);
            $address = is_array($to) ? (is_string(array_key_first($to)) ? array_key_first($to) : (string) reset($to)) : (string) $to;
            EmailLog::record($address, null, get_class($notification), 'failed', $e->getMessage());

            throw $e;
        } finally {
            $this->sending = $this->recipient = null;
        }
    }

    protected function buildView($message)
    {
        if ($message instanceof MailMessage && $this->sending) {
            EmailTemplates::apply($message, $this->sending, $this->recipient);
        }

        return parent::buildView($message);
    }
}
