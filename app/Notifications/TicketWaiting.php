<?php

namespace App\Notifications;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the support inbox: a customer opened or replied to a ticket. */
class TicketWaiting extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Ticket $ticket)
    {
        $this->locale = 'en'; // staff work in English
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $last = $this->ticket->publicMessages()->latest('id')->first();

        return (new MailMessage)
            ->subject('['.$this->ticket->number.'] '.$this->ticket->subject)
            ->line($this->ticket->name.' <'.$this->ticket->email.'> · '.$this->ticket->category)
            ->line((string) str($last?->body)->limit(800))
            ->action('Open in admin', TicketResource::getUrl('view', ['record' => $this->ticket->id], panel: 'admin'));
    }
}
