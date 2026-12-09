<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('admin.users.plural')),
            'staff' => Tab::make(__('admin.users.staff'))->modifyQueryUsing(fn (Builder $q) => $q->staff()),
            'customers' => Tab::make(__('admin.users.customers'))->modifyQueryUsing(fn (Builder $q) => $q->customers()),
        ];
    }
}
