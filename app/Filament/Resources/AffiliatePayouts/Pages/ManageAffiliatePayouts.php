<?php

namespace App\Filament\Resources\AffiliatePayouts\Pages;

use App\Filament\Resources\AffiliatePayouts\AffiliatePayoutResource;
use App\Models\Affiliate;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAffiliatePayouts extends ManageRecords
{
    protected static string $resource = AffiliatePayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('Start a payout'))->createAnother(false)
            ->using(function (array $data) {
                $affiliate = Affiliate::query()->findOrFail($data['affiliate_id']);

                return $affiliate->payouts()->create([
                    'amount' => $affiliate->balance(), 'method' => $affiliate->payout_method, 'details' => $affiliate->payout_details, 'status' => 'requested',
                ]);
            })];
    }
}
