<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Product;
use App\Services\Delivery\DeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "A new version is out": sent to everyone who still has access to the product. */
class ProductUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Product $product, public Order $order, public ?string $message = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = t(setting('general.site_name'));
        $name = t($this->product->name);
        $version = $this->product->activeFiles()->whereNotNull('version')->latest('id')->value('version');

        $mail = (new MailMessage)
            ->subject(__('delivery.update.subject', ['product' => $name]))
            ->greeting(__('delivery.mail.greeting', ['name' => $this->order->customer_name ?: __('delivery.mail.customer')]))
            ->line(__('delivery.update.intro', ['product' => $name, 'version' => $version ? 'v'.$version : '']));

        if (filled($this->message)) {
            $mail->line($this->message);
        }

        return $mail->action(__('delivery.update.action'), app(DeliveryService::class)->downloadsUrl($this->order))
            ->salutation(__('delivery.mail.salutation', ['site' => $site]));
    }
}
