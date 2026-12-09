<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Newsletter double opt-in: "confirm your subscription". */
class ConfirmSubscription extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $url)
    {
        $this->locale = app()->getLocale();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = t(setting('general.site_name'));

        return (new MailMessage)
            ->subject(__('marketing.confirm.subject', ['site' => $site]))
            ->line(__('marketing.confirm.intro', ['site' => $site]))
            ->action(__('marketing.confirm.button'), $this->url)
            ->line(__('marketing.confirm.ignore'));
    }
}
