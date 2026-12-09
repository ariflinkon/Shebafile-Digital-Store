<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\Checkout\PaymentService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
            Action::make('verifyPayment')->label(__('admin.payments.verify'))->icon('heroicon-o-shield-check')->color('gray')
                ->visible(fn (Order $record) => $record->payments()->whereIn('status', ['initiated', 'pending'])->exists())
                ->authorize(fn () => auth('admin')->user()?->can('orders.update'))
                ->action(function (Order $record) {
                    $payment = app(PaymentService::class)->confirm($record->payments()->whereIn('status', ['initiated', 'pending'])->firstOrFail(), 'admin');
                    $this->refreshFormData([]);
                    Notification::make()->title(__('admin.payments.verified', ['status' => $payment->status]))->success()->send();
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
