<?php

namespace App\Services\Mail;

use App\Models\EmailLog;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** The normal mail channel with the branded layout, staff templates (E-mail templates) and a line in the e-mail log when sending fails. */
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

    /**
     * Staff template first (text mode edits the message, custom HTML returns the whole e-mail), then the branded
     * layout. No Markdown or CSS inlining happens while sending: the layout is inline-styled Blade.
     */
    protected function buildView($message)
    {
        if (! $message instanceof MailMessage) {
            return parent::buildView($message);
        }
        $custom = $this->sending ? EmailTemplates::apply($message, $this->sending, $this->recipient) : null;
        if ($message->view && $custom === null) {
            return parent::buildView($message);
        }
        $html = $custom ?? BrandedMail::render($message);

        return ['html' => new HtmlString($html), 'text' => new HtmlString(EmailHtml::toText($html))];
    }
}
