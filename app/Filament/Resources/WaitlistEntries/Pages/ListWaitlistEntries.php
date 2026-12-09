<?php

namespace App\Filament\Resources\WaitlistEntries\Pages;

use App\Filament\Actions\ExportCsvAction;
use App\Filament\Resources\WaitlistEntries\WaitlistEntryResource;
use App\Models\WaitlistEntry;
use Filament\Resources\Pages\ListRecords;

class ListWaitlistEntries extends ListRecords
{
    protected static string $resource = WaitlistEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportCsvAction::make('waitlist', 'customers.export', [
                'product' => fn (WaitlistEntry $e) => t($e->product?->name),
                'email' => fn (WaitlistEntry $e) => $e->email,
                'name' => fn (WaitlistEntry $e) => $e->name,
                'joined_at' => fn (WaitlistEntry $e) => $e->created_at,
                'emailed_at' => fn (WaitlistEntry $e) => $e->notified_at,
            ], ['product:id,name']),
        ];
    }
}
