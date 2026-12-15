<?php

namespace App\Notifications;

use App\Models\Order;
use App\Services\Auth\OrderCredentials;
use App\Services\Delivery\DeliveryService;
use App\Services\Invoices\InvoiceService;
use App\Services\Mail\BrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Order confirmation + digital delivery: sent right after payment (queued only if sending fails) and when staff
 * resend it. Two parts a buyer scans for: the product links (Google Drive buttons straight in the e-mail, plus the
 * downloads page) and the account login (e-mail as username, the generated password, sign-in link).
 */
class OrderDelivery extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Values worked out once per send (signed links must match between the body and the placeholders). */
    protected ?array $parts = null;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    protected function parts(): array
    {
        if ($this->parts !== null) {
            return $this->parts;
        }
        $delivery = app(DeliveryService::class);
        $credentials = app(OrderCredentials::class);
        $order = $this->order->loadMissing(['user', 'items']);
        $downloadsUrl = $delivery->downloadsUrl($order);
        $canSet = $order->user && $credentials->canSetPassword($order, viaMail: true);
        $password = $canSet ? $credentials->defaultPassword($order) : null;

        return $this->parts = [
            'site' => BrandedMail::siteName(),
            'entitlements' => $delivery->entitlementsFor($order),
            'downloads_url' => $downloadsUrl,
            'can_set' => $canSet,
            'password' => $password,
            // The account already has a password of the customer's own choosing (not shown, never stored).
            'own_password' => $canSet && ! $password && $order->user->hasPassword() && ! $order->user->must_set_password,
            'set_url' => $canSet ? $credentials->setPasswordUrl($order, viaMail: true) : null,
            'login_url' => route('login'),
            'email' => $order->user?->email ?: (string) $order->customer_email,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->parts();
        $order = $this->order;

        $mail = (new MailMessage)
            ->subject(__('delivery.mail.subject', ['number' => $order->number, 'site' => $p['site']]))
            ->greeting(__('delivery.mail.greeting', ['name' => $order->customer_name ?: __('delivery.mail.customer')]))
            ->line(__('delivery.mail.intro', ['number' => $order->number]));
        $mail->viewData['preheader'] = __('mail.delivery.preheader', ['number' => $order->number]);

        // 1. The products: Google Drive buttons right here, and the downloads page.
        $mail->line(new HtmlString(BrandedMail::label(__('mail.delivery.files')).BrandedMail::driveLinks($p['entitlements'], $p['downloads_url'])));

        // 2. Account login: e-mail = username, the generated password while it is still the password.
        if ($p['can_set']) {
            $mail->line(new HtmlString(BrandedMail::credentials($p['email'], $p['password'], $p['login_url'], $p['set_url'], $p['own_password'])));
        } else {
            $mail->line(__('delivery.mail.account', ['url' => route('account.downloads')]));
        }

        // 3. What was bought.
        $mail->line(new HtmlString(BrandedMail::label(__('mail.delivery.summary')).BrandedMail::productList($order)));

        if (setting('invoice.attach_to_email', true) && $order->isPaid()) {
            $invoices = app(InvoiceService::class);
            $mail->attachData($invoices->pdf($order), $invoices->filename($order), ['mime' => 'application/pdf']);
        }

        return $mail->salutation(__('delivery.mail.salutation', ['site' => $p['site']]));
    }

    /** Text placeholders for a custom template. */
    public function templateVars(): array
    {
        $p = $this->parts();
        $order = $this->order;

        return [
            'customer_name' => $order->customer_name ?: __('delivery.mail.customer'),
            'name' => $order->customer_name ?: __('delivery.mail.customer'),
            'customer_email' => (string) $order->customer_email,
            'order_number' => $order->number,
            'number' => $order->number,
            'order_total' => money($order->total, 'BDT', false),
            'order_date' => ($order->paid_at ?? $order->created_at ?? now())->translatedFormat('j F Y'),
            'downloads_url' => $p['downloads_url'],
            'login_email' => $p['email'],
            'default_password' => (string) $p['password'],
            'set_password_url' => (string) $p['set_url'],
        ];
    }

    /** HTML placeholders for a custom template. */
    public function templateBlocks(): array
    {
        $p = $this->parts();

        return [
            'product_list' => BrandedMail::productList($this->order),
            'drive_links' => BrandedMail::driveLinks($p['entitlements'], $p['downloads_url']),
            'downloads_button' => BrandedMail::button(__('delivery.mail.action'), $p['downloads_url']),
            'credentials_box' => $p['can_set'] ? BrandedMail::credentials($p['email'], $p['password'], $p['login_url'], $p['set_url'], $p['own_password']) : '',
        ];
    }
}
