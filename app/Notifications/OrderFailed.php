<?php

namespace App\Notifications;

use App\Http\Controllers\Shop\CheckoutController;
use App\Services\Mail\BrandedMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/** To the customer when the payment of an order fails, with a one-click "retry payment" button. */
class OrderFailed extends OrderStatusNotification
{
    /** The order's own page (keyed link): it shows the "pay again" button while the order can still be paid. */
    protected function retryUrl(): string
    {
        return CheckoutController::receivedUrl($this->order);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order;
        $mail = (new MailMessage)
            ->subject(__('mail.failed.subject', ['number' => $order->number]))
            ->greeting(__('delivery.mail.greeting', ['name' => $this->customerName()]))
            ->line(new HtmlString(BrandedMail::panel('<p style="margin:0;font-size:15px;line-height:23px;color:#1B1356">'
                .e(__('mail.failed.intro', ['number' => $order->number])).'</p>', 'alert')))
            ->line(new HtmlString(BrandedMail::productList($order)))
            ->action(__('mail.failed.action'), $this->retryUrl())
            ->line(__('mail.failed.help'))
            ->salutation(__('delivery.mail.salutation', ['site' => BrandedMail::siteName()]));
        $mail->viewData['preheader'] = __('mail.failed.preheader');

        return $mail;
    }

    public function templateVars(): array
    {
        return parent::templateVars() + ['retry_url' => $this->retryUrl()];
    }

    public function templateBlocks(): array
    {
        return parent::templateBlocks() + ['retry_button' => BrandedMail::button(__('mail.failed.action'), $this->retryUrl())];
    }
}
