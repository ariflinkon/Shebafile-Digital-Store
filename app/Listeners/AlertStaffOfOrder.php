<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Models\User;
use App\Notifications\NewOrderAlert;
use Illuminate\Support\Facades\Notification;

/** "New order" in the admin bell for staff who can see orders, and an e-mail if set (Settings → General → Orders). */
class AlertStaffOfOrder
{
    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        if ($order->created_via === 'import') {
            return;
        }

        if (setting('general.new_order_bell', true)) {
            $staff = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
                ->orWhereHas('permissions', fn ($q) => $q->where('name', 'orders.view'))
                ->orWhereHas('roles.permissions', fn ($q) => $q->where('name', 'orders.view'))
                ->get();
            Notification::send($staff, new NewOrderAlert($order));
        }
        foreach (array_filter((array) setting('general.admin_order_alert_emails', [])) as $email) {
            Notification::route('mail', $email)->notify(new NewOrderAlert($order, ['mail']));
        }
    }
}
