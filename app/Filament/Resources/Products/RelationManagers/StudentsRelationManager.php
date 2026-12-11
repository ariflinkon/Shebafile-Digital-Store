<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Entitlement;
use App\Models\Product;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Everyone who bought the product: access state and downloads. */
class StudentsRelationManager extends RelationManager
{
    protected static string $relationship = 'entitlements';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return $ownerRecord instanceof Product && $ownerRecord->isCourse() ? __('admin.courses.students') : __('admin.delivery.buyers');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth('admin')->user()?->can('orders.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user:id,name,email', 'order:id,number']))
            ->columns([
                TextColumn::make('email')->label(__('admin.common.email'))->searchable()
                    ->description(fn (Entitlement $record) => $record->user?->name),
                TextColumn::make('order.number')->label(__('admin.orders.label'))
                    ->url(fn (Entitlement $record) => OrderResource::getUrl('view', ['record' => $record->order_id])),
                TextColumn::make('downloads_used')->label(__('admin.delivery.downloads'))
                    ->formatStateUsing(fn ($state, Entitlement $record) => $state.' / '.($record->download_limit ?? '∞')),
                TextColumn::make('state')->label(__('admin.common.status'))->badge()
                    ->getStateUsing(fn (Entitlement $record) => $record->blockReason() ?? 'active')
                    ->formatStateUsing(fn (string $state) => __("admin.delivery.state.{$state}"))
                    ->color(fn (string $state) => $state === 'active' ? 'success' : 'danger'),
                TextColumn::make('created_at')->label(__('admin.courses.enrolled_at'))->dateTime('d M Y')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('revoked_at')->label(__('admin.delivery.state.revoked'))->nullable(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
