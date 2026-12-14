<?php

namespace App\Notifications;

use App\Services\Mail\BrandedMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/** To the customer when an order is cancelled (by staff, by the payment page, or unpaid orders expiring). */
class OrderCancelled extends OrderStatusNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order;
        $mail = (new MailMessage)
            ->subject(__('mail.cancelled.subject', ['number' => $order->number]))
            ->greeting(__('delivery.mail.greeting', ['name' => $this->customerName()]))
            ->line(__('mail.cancelled.intro', ['number' => $order->number]))
            ->line(new HtmlString(BrandedMail::productList($order)))
            ->line(__('mail.cancelled.help'))
            ->action(__('mail.cancelled.action'), url('/'))
            ->salutation(__('delivery.mail.salutation', ['site' => BrandedMail::siteName()]));
        $mail->viewData['preheader'] = __('mail.cancelled.preheader', ['number' => $order->number]);

        return $mail;
    }

    public function templateVars(): array
    {
        return parent::templateVars() + ['shop_url' => url('/')];
    }
}
