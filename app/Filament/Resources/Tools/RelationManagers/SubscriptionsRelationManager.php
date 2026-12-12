<?php

namespace App\Filament\Resources\Tools\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\ToolSubscription;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Who bought a plan for this tool, until when; a plan can be taken back. */
class SubscriptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'subscriptions';

    protected static ?string $title = 'Plans bought';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label(__('Customer'))->description(fn (ToolSubscription $r) => $r->user?->email)->searchable(),
                TextColumn::make('months')->label(__('Months')),
                TextColumn::make('amount')->label(__('Paid'))->formatStateUsing(fn ($state) => money($state, 'BDT', false)),
                TextColumn::make('starts_at')->label(__('From'))->dateTime('d M Y'),
                TextColumn::make('ends_at')->label(__('Until'))->dateTime('d M Y')->sortable(),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->state(fn (ToolSubscription $r) => $r->revoked_at ? __('Revoked') : ($r->isCurrent() ? __('Active') : ($r->starts_at->isFuture() ? __('Queued') : __('Ended'))))
                    ->color(fn (ToolSubscription $r) => $r->revoked_at ? 'danger' : ($r->isCurrent() ? 'success' : 'gray')),
                TextColumn::make('order.number')->label(__('Order'))->url(fn (ToolSubscription $r) => $r->order_id ? OrderResource::getUrl('view', ['record' => $r->order_id]) : null),
            ])
            ->filters([TernaryFilter::make('current')->label(__('Active now'))->queries(true: fn ($q) => $q->current(), false: fn ($q) => $q->where(fn ($q) => $q->whereNotNull('revoked_at')->orWhere('ends_at', '<=', now())))])
            ->recordActions([
                Action::make('revoke')->label(__('Revoke'))->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()
                    ->visible(fn (ToolSubscription $r) => ! $r->revoked_at && $r->ends_at->isFuture())
                    ->action(fn (ToolSubscription $r) => $r->update(['revoked_at' => now()])),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
