<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Actions\ExportCsvAction;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportCsvAction::make('customers', 'customers.export', [
                'id' => fn (User $u) => $u->id,
                'name' => fn (User $u) => $u->name,
                'email' => fn (User $u) => $u->email,
                'phone' => fn (User $u) => $u->phone,
                'country' => fn (User $u) => $u->country,
                'status' => fn (User $u) => $u->status,
                'paid_orders' => fn (User $u) => (int) $u->paid_orders,
                'spent_bdt' => fn (User $u) => round((float) $u->spent, 2),
                'email_marketing' => fn (User $u) => $u->email_marketing_consent,
                'sms_whatsapp_marketing' => fn (User $u) => $u->phone_marketing_consent,
                'source' => fn (User $u) => $u->source,
                'registered_at' => fn (User $u) => $u->created_at,
                'last_login_at' => fn (User $u) => $u->last_login_at,
            ], modifyQuery: fn (Builder $query) => $query
                ->withCount(['orders as paid_orders' => fn (Builder $query) => $query->paid()])
                ->withSum(['orders as spent' => fn (Builder $query) => $query->paid()], 'total')),
            CreateAction::make(),
        ];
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
