<?php

namespace App\Notifications;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\Mail\BrandedMail;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** Staff alert for a paid order: the bell in the admin, and an e-mail when an address is set. */
class NewOrderAlert extends Notification
{
    use Queueable;

    public function __construct(public Order $order, public array $channels = ['database'])
    {
        $this->locale = 'en';
    }

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    protected function title(): string
    {
        return 'New order '.$this->order->number.' · '.number_format((float) $this->order->total, 0).' BDT';
    }

    protected function url(): string
    {
        return OrderResource::getUrl('view', ['record' => $this->order], panel: 'admin');
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title())
            ->body(($this->order->customer_name ?: $this->order->customer_email).' · '.$this->order->items()->pluck('name')->take(3)->join(', '))
            ->icon('heroicon-o-shopping-bag')->iconColor('success')
            ->actions([Action::make('view')->label('Open')->url($this->url())->markAsRead()])
            ->getDatabaseMessage();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order;
        $mail = (new MailMessage)->subject($this->title())
            ->line(__('mail.alert.intro'))
            ->line(new HtmlString(BrandedMail::panel($this->details(), 'success')))
            ->line(new HtmlString(BrandedMail::productList($order)))
            ->action(__('mail.alert.action'), $this->url())
            ->salutation(BrandedMail::siteName());
        $mail->viewData['preheader'] = ($order->customer_name ?: $order->customer_email).' · '.$order->items->pluck('name')->take(2)->join(', ');

        return $mail;
    }

    /** Customer and payment, as a compact two-column table. */
    protected function details(): string
    {
        $order = $this->order;
        $rows = [
            __('mail.alert.customer') => e($order->customer_name ?: '—').'<br><a href="mailto:'.e($order->customer_email).'" style="color:#771095;text-decoration:none">'.e($order->customer_email).'</a>'
                .($order->customer_phone ? ' · '.e($order->customer_phone) : ''),
            __('mail.alert.payment') => e($order->payment_method_title ?: '—').($order->transaction_id ? ' · '.e($order->transaction_id) : ''),
        ];
        $html = BrandedMail::label('#'.$order->number.' · '.number_format((float) $order->total, 0).' BDT')
            .'<table role="presentation" cellpadding="0" cellspacing="0" border="0">';
        foreach ($rows as $label => $value) {
            $html .= '<tr><td style="padding:3px 14px 3px 0;font-size:13px;line-height:20px;color:#5E5679;vertical-align:top;white-space:nowrap">'.e($label).'</td>'
                .'<td style="padding:3px 0;font-size:14px;line-height:20px;color:#1B1356">'.$value.'</td></tr>';
        }

        return $html.'</table>';
    }

    public function templateVars(): array
    {
        $order = $this->order;

        return [
            'customer_name' => $order->customer_name ?: '—',
            'customer_email' => (string) $order->customer_email,
            'customer_phone' => (string) $order->customer_phone,
            'order_number' => $order->number,
            'number' => $order->number,
            'order_total' => number_format((float) $order->total, 0).' BDT',
            'order_date' => ($order->paid_at ?? $order->created_at ?? now())->format('j M Y, g:i A'),
            'payment_method' => (string) ($order->payment_method_title ?: '—'),
            'admin_order_url' => $this->url(),
        ];
    }

    public function templateBlocks(): array
    {
        return ['product_list' => BrandedMail::productList($this->order)];
    }
}
