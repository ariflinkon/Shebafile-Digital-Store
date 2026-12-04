<?php

namespace App\Filament\Resources\GiftCards\Pages;

use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Models\GiftCard;
use App\Services\GiftCards\GiftCardService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageGiftCards extends ManageRecords
{
    protected static string $resource = GiftCardResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()
            ->mutateDataUsing(fn (array $data) => $data + ['created_by' => auth('admin')->id(), 'locale' => app()->getLocale()])
            ->after(function (GiftCard $record) {
                if ($record->recipient_email) {
                    app(GiftCardService::class)->send($record, $record->recipient_email, $record->recipient_name, $record->message, $record->sender_name);
                }
            })];
    }
}
