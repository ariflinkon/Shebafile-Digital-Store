<?php

namespace App\Notifications;

use App\Models\Order;
use App\Services\Delivery\DeliveryService;
use App\Services\Invoices\InvoiceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Your files are ready": sent after payment and when staff resend it. */
class OrderDelivery extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $delivery = app(DeliveryService::class);
        $order = $this->order->loadMissing('user');
        $site = t(setting('general.site_name'));
        $entitlements = $delivery->entitlementsFor($order);
        $licenses = $order->licenses()->with('product')->where('status', 'active')->get();

        $mail = (new MailMessage)
            ->subject(__('delivery.mail.subject', ['number' => $order->number, 'site' => $site]))
            ->greeting(__('delivery.mail.greeting', ['name' => $order->customer_name ?: __('delivery.mail.customer')]))
            ->line(__('delivery.mail.intro', ['number' => $order->number]));

        foreach ($entitlements as $entitlement) {
            $product = $entitlement->product;
            $line = '**'.t($product->name).'**';
            if ($entitlement->download_limit !== null) {
                $line .= ' · '.__('delivery.downloads_left', ['count' => $entitlement->remainingDownloads()]);
            }
            if ($entitlement->expires_at) {
                $line .= ' · '.__('delivery.available_until', ['date' => $entitlement->expires_at->translatedFormat('j F Y')]);
            }
            $mail->line($line);
            if ($product->isCourse()) {
                $mail->line(__('delivery.mail.course', ['url' => route('learn.start', $product->slug)]));
            }
            if ($note = t($product->purchase_note)) {
                $mail->line($note);
            }
        }

        foreach ($licenses as $license) {
            $mail->line(__('delivery.mail.license', ['product' => t($license->product?->name), 'key' => $license->key]));
        }

        $mail->action(__('delivery.mail.action'), $delivery->downloadsUrl($order))
            ->line(__('delivery.mail.link_valid', ['days' => (int) setting('delivery.order_link_days', 30)]));

        if ($order->user && ! $order->user->hasPassword()) {
            $mail->line(__('delivery.mail.claim', ['url' => route('password.request', ['email' => $order->customer_email])]));
        } else {
            $mail->line(__('delivery.mail.account', ['url' => route('account.downloads')]));
        }

        if (setting('invoice.attach_to_email', true) && $this->order->isPaid()) {
            $invoices = app(InvoiceService::class);
            $mail->attachData($invoices->pdf($this->order), $invoices->filename($this->order), ['mime' => 'application/pdf']);
        }

        return $mail->salutation(__('delivery.mail.salutation', ['site' => $site]));
    }
}
