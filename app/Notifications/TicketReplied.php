<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the customer: the staff reply, in full, with a link to answer. */
class TicketReplied extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Ticket $ticket, public TicketMessage $message)
    {
        $this->locale = $ticket->locale ?: config('app.locale');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('content.support.mail_replied_subject', ['number' => $this->ticket->number, 'subject' => $this->ticket->subject]))
            ->greeting(__('content.support.mail_hello', ['name' => strtok($this->ticket->name, ' ')]));
        foreach (preg_split("/\n{2,}/", $this->message->body) as $paragraph) {
            $mail->line($paragraph);
        }

        return $mail->action(__('content.support.mail_view'), $this->ticket->privateUrl())
            ->salutation(__('content.support.mail_signature', ['name' => $this->message->authorName()]));
    }
}
