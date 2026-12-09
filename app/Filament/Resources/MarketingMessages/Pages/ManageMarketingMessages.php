<?php

namespace App\Filament\Resources\MarketingMessages\Pages;

use App\Filament\Resources\MarketingMessages\MarketingMessageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMarketingMessages extends ManageRecords
{
    protected static string $resource = MarketingMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
