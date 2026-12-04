<?php

namespace App\Notifications;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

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
        $mail = (new MailMessage)->subject($this->title())
            ->line(($this->order->customer_name ?: '—').' <'.$this->order->customer_email.'>');
        foreach ($this->order->items as $item) {
            $mail->line('• '.$item->name.' × '.$item->quantity);
        }

        return $mail->line('Paid with: '.($this->order->payment_method_title ?: '—'))->action('Open the order', $this->url());
    }
}
