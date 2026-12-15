<?php

namespace App\Notifications;

use App\Models\Order;
use App\Services\Mail\BrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Shared parts of the order status e-mails to the customer (cancelled, failed). */
abstract class OrderStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Order $order)
    {
        $this->locale = $order->locale ?: config('app.locale');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    protected function customerName(): string
    {
        return $this->order->customer_name ?: __('delivery.mail.customer');
    }

    public function templateVars(): array
    {
        return [
            'customer_name' => $this->customerName(),
            'name' => $this->customerName(),
            'customer_email' => (string) $this->order->customer_email,
            'order_number' => $this->order->number,
            'number' => $this->order->number,
            'order_total' => money($this->order->total, 'BDT', false),
            'order_date' => ($this->order->created_at ?? now())->translatedFormat('j F Y'),
        ];
    }

    public function templateBlocks(): array
    {
        return ['product_list' => BrandedMail::productList($this->order)];
    }
}
