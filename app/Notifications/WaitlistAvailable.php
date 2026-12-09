<?php

namespace App\Notifications;

use App\Models\WaitlistEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "X is now available" to someone on the product's waitlist. */
class WaitlistAvailable extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public WaitlistEntry $entry)
    {
        $this->locale = $entry->locale ?: config('app.locale');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $product = $this->entry->product;
        $name = t($product->name, $this->locale);

        return (new MailMessage)
            ->subject(__('waitlist.mail.subject', ['product' => $name], $this->locale))
            ->greeting(__('waitlist.mail.greeting', ['name' => $this->entry->name ?: __('waitlist.mail.friend', [], $this->locale)], $this->locale))
            ->line(__('waitlist.mail.intro', ['product' => $name], $this->locale))
            ->action(__('waitlist.mail.button', [], $this->locale), $product->url($this->locale))
            ->line(__('waitlist.mail.outro', [], $this->locale))
            ->salutation(__('waitlist.mail.salutation', ['site' => t(setting('general.site_name'), $this->locale)], $this->locale));
    }
}
