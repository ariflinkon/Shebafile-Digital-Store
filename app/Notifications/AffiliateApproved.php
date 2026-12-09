<?php

namespace App\Notifications;

use App\Models\Affiliate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AffiliateApproved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Affiliate $affiliate) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('affiliates.mail.approved_subject'))
            ->greeting(__('affiliates.gift.hello', ['name' => strtok((string) $notifiable->name, ' ')]))
            ->line(__('affiliates.mail.approved_line', ['rate' => rtrim(rtrim(number_format($this->affiliate->rate(), 2), '0'), '.')]))
            ->line(__('affiliates.mail.your_link').' '.$this->affiliate->link())
            ->action(__('affiliates.mail.dashboard'), route('affiliate.dashboard'));
    }
}
