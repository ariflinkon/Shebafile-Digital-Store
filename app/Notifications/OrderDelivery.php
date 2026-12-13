<?php

namespace App\Notifications;

use App\Models\Order;
use App\Services\Auth\OrderCredentials;
use App\Services\Delivery\DeliveryService;
use App\Services\Invoices\InvoiceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Your files are ready": sent right after payment (queued only if sending fails) and when staff resend it. */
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
            if ($note = t($product->purchase_note)) {
                $mail->line($note);
            }
        }

        $mail->action(__('delivery.mail.action'), $delivery->downloadsUrl($order))
            ->line(__('delivery.mail.link_valid', ['days' => (int) setting('delivery.order_link_days', 30)]));

        // Account made at checkout: e-mail = username, the generated password, and a direct "set your password" link.
        $credentials = app(OrderCredentials::class);
        if ($order->user && $credentials->canSetPassword($order, viaMail: true)) {
            $setUrl = $credentials->setPasswordUrl($order, viaMail: true);
            if ($password = $credentials->defaultPassword($order)) {
                $mail->line('**'.__('delivery.mail.login_title').'**')
                    ->line(__('delivery.mail.login_email', ['email' => $order->user->email]))
                    ->line(__('delivery.mail.login_password', ['password' => $password]))
                    ->line(__('delivery.mail.login_change', ['url' => $setUrl, 'login' => route('login')]));
            } else {
                $mail->line(__('delivery.mail.claim', ['url' => $setUrl]));
            }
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
