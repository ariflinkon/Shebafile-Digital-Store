<?php

namespace App\Filament\Resources\Tools\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\ToolUnlock;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** One-time unlocks of this tool. */
class UnlocksRelationManager extends RelationManager
{
    protected static string $relationship = 'unlocks';

    protected static ?string $title = 'One-time unlocks & export payments';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label(__('Customer'))->description(fn (ToolUnlock $r) => $r->user?->email)->searchable(),
                TextColumn::make('scope')->label(__('Type'))->badge()
                    ->formatStateUsing(fn ($state) => $state === 'export' ? __('Export (PDF / Excel / Word)') : __('Full tool'))
                    ->color(fn ($state) => $state === 'export' ? 'warning' : 'primary'),
                TextColumn::make('amount')->label(__('Paid'))->formatStateUsing(fn ($state) => money($state, 'BDT', false)),
                TextColumn::make('created_at')->label(__('Bought'))->dateTime('d M Y, g:i A')->sortable(),
                TextColumn::make('expires_at')->label(__('Until'))->dateTime('d M Y, g:i A')->placeholder(__('For good')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->state(fn (ToolUnlock $r) => $r->revoked_at ? __('Revoked') : ($r->isCurrent() ? __('Active') : __('Ended')))
                    ->color(fn (ToolUnlock $r) => $r->revoked_at ? 'danger' : ($r->isCurrent() ? 'success' : 'gray')),
                TextColumn::make('order.number')->label(__('Order'))->url(fn (ToolUnlock $r) => $r->order_id ? OrderResource::getUrl('view', ['record' => $r->order_id]) : null),
            ])
            ->recordActions([
                Action::make('revoke')->label(__('Revoke'))->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()
                    ->visible(fn (ToolUnlock $r) => $r->isCurrent())
                    ->action(fn (ToolUnlock $r) => $r->update(['revoked_at' => now()])),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
