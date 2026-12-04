<?php

namespace App\Filament\Resources\Licenses\RelationManagers;

use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Domains/devices using a license. Removing one frees the slot. */
class ActivationsRelationManager extends RelationManager
{
    protected static string $relationship = 'activations';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.licenses.activations');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('instance')
            ->columns([
                TextColumn::make('instance')->label(__('admin.licenses.instance'))->searchable(),
                TextColumn::make('ip_address')->label('IP')->placeholder('—'),
                TextColumn::make('created_at')->label(__('admin.licenses.activated_at'))->dateTime('d M Y, h:i A'),
                TextColumn::make('last_checked_at')->label(__('admin.licenses.last_checked'))->since()->placeholder('—'),
            ])
            ->recordActions([
                DeleteAction::make()->label(__('admin.licenses.deactivate'))
                    ->authorize(fn () => auth('admin')->user()?->can('licenses.manage')),
            ]);
    }
}
