<?php

namespace App\Notifications;

use App\Models\AffiliatePayout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AffiliatePaid extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public AffiliatePayout $payout) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('affiliates.mail.paid_subject', ['amount' => money($this->payout->amount, 'BDT', false)]))
            ->greeting(__('affiliates.gift.hello', ['name' => strtok((string) $notifiable->name, ' ')]))
            ->line(__('affiliates.mail.paid_line', [
                'amount' => money($this->payout->amount, 'BDT', false),
                'method' => __('affiliates.methods.'.($this->payout->method ?? 'bank')),
                'reference' => $this->payout->reference ?: '—',
            ]))
            ->action(__('affiliates.mail.dashboard'), route('affiliate.dashboard'));
    }
}
