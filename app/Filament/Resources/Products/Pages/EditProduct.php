<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\Delivery\DeliveryService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label(__('View'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn (Product $record) => $record->url(), shouldOpenInNewTab: true),
            // After uploading a new version: tell the buyers who still have access.
            Action::make('notifyBuyers')->label(__('admin.delivery.notify_buyers'))->icon('heroicon-o-megaphone')->color('gray')
                ->authorize(fn () => auth('admin')->user()?->can('products.update'))
                ->visible(fn (Product $record) => $record->entitlements()->exists())
                ->requiresConfirmation()
                ->modalDescription(__('admin.delivery.notify_buyers_hint'))
                ->schema([Textarea::make('message')->label(__('admin.delivery.update_message'))->rows(3)->maxLength(1000)])
                ->action(function (Product $record, array $data) {
                    $count = app(DeliveryService::class)->notifyUpdate($record, $data['message'] ?? null);
                    activity('products')->performedOn($record)->causedBy(auth('admin')->user())
                        ->withProperties(['recipients' => $count])->log('update_notification_sent');
                    Notification::make()->title(__('admin.delivery.notified', ['count' => $count]))->success()->send();
                }),
            DeleteAction::make(),
        ];
    }

    /** The "Saved" message carries a View button straight to the product page. */
    protected function getSavedNotification(): ?Notification
    {
        return parent::getSavedNotification()?->actions([
            Action::make('view')->label(__('View'))->button()->url($this->getRecord()->url(), shouldOpenInNewTab: true),
        ]);
    }
}
