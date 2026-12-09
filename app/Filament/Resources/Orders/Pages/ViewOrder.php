<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\Checkout\PaymentService;
use App\Services\Delivery\DeliveryService;
use App\Services\Invoices\InvoiceService;
use App\Services\Orders\OrderAdminService;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return __('admin.orders.label').' #'.$this->getRecord()->number;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invoice')->label(__('Invoice'))->icon('heroicon-o-document-arrow-down')->color('gray')
                ->action(function (Order $record) {
                    $invoices = app(InvoiceService::class);
                    $pdf = $invoices->pdf($record);

                    return response()->streamDownload(fn () => print ($pdf), $invoices->filename($record), ['Content-Type' => 'application/pdf']);
                }),
            Action::make('changeStatus')->label(__('admin.orders.change_status'))->icon('heroicon-o-arrow-path')
                ->authorize(fn () => auth('admin')->user()?->can('orders.update'))
                ->fillForm(fn (Order $record) => ['status' => $record->status])
                ->schema([
                    Select::make('status')->label(__('admin.common.status'))->options(Order::statusOptions())->native(false)->required(),
                    Textarea::make('note')->label(__('admin.orders.note_optional'))->rows(2),
                ])
                ->action(function (Order $record, array $data) {
                    $old = $record->status;
                    if ($old === $data['status']) {
                        return;
                    }
                    $record->status = $data['status'];
                    $record->completed_at = $data['status'] === 'completed' ? ($record->completed_at ?? now()) : $record->completed_at;
                    $record->cancelled_at = $data['status'] === 'cancelled' ? now() : $record->cancelled_at;
                    $record->save();
                    $record->addNote(trim(__('admin.orders.status_changed', [
                        'from' => __("admin.orders.status.{$old}"),
                        'to' => __("admin.orders.status.{$data['status']}"),
                    ]).' '.($data['note'] ?? '')), auth('admin')->user());
                    Notification::make()->title(__('admin.common.saved'))->success()->send();
                }),
            Action::make('refund')->label(__('Refund'))->icon('heroicon-o-receipt-refund')->color('danger')
                ->visible(fn (Order $record) => $record->isPaid() && (float) $record->total - (float) $record->refunded_total > 0)
                ->authorize(fn () => auth('admin')->user()?->can('orders.refund'))
                ->modalDescription(__('Record money you have given back (through EPS, bKash or the bank). The full amount marks the order refunded and removes all access; a smaller amount keeps the order and removes access only to the items you tick.'))
                ->fillForm(fn (Order $record) => ['amount' => round((float) $record->total - (float) $record->refunded_total, 2)])
                ->schema([
                    TextInput::make('amount')->label(__('Amount'))->numeric()->prefix('৳')->required()->minValue(1)
                        ->maxValue(fn (Order $record) => round((float) $record->total - (float) $record->refunded_total, 2)),
                    CheckboxList::make('items')->label(__('Remove access to'))
                        ->options(fn (Order $record) => $record->items()->pluck('name', 'id')->all())
                        ->helperText(__('Only for a partial refund. A full refund always removes everything.')),
                    Textarea::make('reason')->label(__('Reason'))->required()->rows(2)->maxLength(500),
                ])
                ->action(function (Order $record, array $data) {
                    app(OrderAdminService::class)->refund($record, (float) $data['amount'], $data['reason'], array_map('intval', $data['items'] ?? []), auth('admin')->user());
                    $this->refreshFormData(['status', 'refunded_total']);
                    Notification::make()->title(__('Refund recorded.'))->success()->send();
                }),
            Action::make('verifyPayment')->label(__('admin.payments.verify'))->icon('heroicon-o-shield-check')->color('gray')
                ->visible(fn (Order $record) => $record->payments()->whereIn('status', ['initiated', 'pending'])->exists())
                ->authorize(fn () => auth('admin')->user()?->can('orders.update'))
                ->action(function (Order $record) {
                    $payment = app(PaymentService::class)->confirm($record->payments()->whereIn('status', ['initiated', 'pending'])->firstOrFail(), 'admin');
                    $this->refreshFormData([]);
                    Notification::make()->title(__('admin.payments.verified', ['status' => $payment->status]))->success()->send();
                }),
            Action::make('resendDelivery')->label(__('admin.delivery.resend'))->icon('heroicon-o-envelope')->color('gray')
                ->visible(fn (Order $record) => $record->isPaid())
                ->authorize(fn () => auth('admin')->user()?->can('orders.resend_delivery'))
                ->requiresConfirmation()
                ->modalDescription(fn (Order $record) => __('admin.delivery.resend_confirm', ['email' => $record->customer_email ?: '—']))
                ->action(function (Order $record) {
                    $delivery = app(DeliveryService::class);
                    $delivery->grant($record); // make sure access exists (e.g. product files added after the sale)
                    if (! $delivery->sendDeliveryEmail($record)) {
                        Notification::make()->title(__('admin.delivery.no_email'))->danger()->send();

                        return;
                    }
                    $record->addNote(__('admin.delivery.resent_note', ['email' => $record->customer_email]), auth('admin')->user());
                    Notification::make()->title(__('admin.delivery.resent'))->success()->send();
                }),
            Action::make('resetDownloads')->label(__('admin.delivery.reset'))->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (Order $record) => $record->entitlements()->exists())
                ->authorize(fn () => auth('admin')->user()?->can('orders.update'))
                ->requiresConfirmation()
                ->modalDescription(__('admin.delivery.reset_confirm'))
                ->schema([
                    TextInput::make('extend_days')->label(__('admin.delivery.extend_days'))->numeric()->minValue(1)->maxValue(3650),
                ])
                ->action(function (Order $record, array $data) {
                    $record->entitlements()->update(array_filter([
                        'downloads_used' => 0,
                        'expires_at' => filled($data['extend_days'] ?? null) ? now()->addDays((int) $data['extend_days']) : null,
                    ], fn ($v) => $v !== null));
                    $record->addNote(__('admin.delivery.reset_note'), auth('admin')->user());
                    Notification::make()->title(__('admin.common.saved'))->success()->send();
                }),
            Action::make('addNote')->label(__('admin.orders.add_note'))->icon('heroicon-o-chat-bubble-left-ellipsis')->color('gray')
                ->authorize(fn () => auth('admin')->user()?->can('orders.view'))
                ->schema([
                    Textarea::make('note')->label(__('admin.orders.note'))->required()->rows(3),
                    Toggle::make('is_customer_visible')->label(__('admin.orders.customer_visible')),
                ])
                ->action(function (Order $record, array $data) {
                    $record->addNote($data['note'], auth('admin')->user(), (bool) ($data['is_customer_visible'] ?? false));
                    Notification::make()->title(__('admin.common.saved'))->success()->send();
                }),
        ];
    }
}
