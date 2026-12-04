<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the customer: "We got your message" with a private link to the ticket. */
class TicketReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Ticket $ticket)
    {
        $this->locale = $ticket->locale ?: config('app.locale');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('content.support.mail_received_subject', ['number' => $this->ticket->number]))
            ->greeting(__('content.support.mail_hello', ['name' => strtok($this->ticket->name, ' ')]))
            ->line(__('content.support.mail_received_line', ['subject' => $this->ticket->subject]))
            ->action(__('content.support.mail_view'), $this->ticket->privateUrl())
            ->line(__('content.support.mail_reply_hint'));
    }
}
