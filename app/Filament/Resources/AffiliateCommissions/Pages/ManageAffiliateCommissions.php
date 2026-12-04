<?php

namespace App\Filament\Resources\AffiliateCommissions\Pages;

use App\Filament\Resources\AffiliateCommissions\AffiliateCommissionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAffiliateCommissions extends ManageRecords
{
    protected static string $resource = AffiliateCommissionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('Add commission'))
            ->mutateDataUsing(fn (array $data) => $data + ['source' => 'manual', 'status' => 'approved', 'approved_at' => now(), 'rate' => 0, 'base_amount' => 0])];
    }
}
