<?php

namespace App\Filament\Resources\Webhooks\RelationManagers;

use App\Models\WebhookDelivery;
use App\Services\Integrations\WebhookDispatcher;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** The last 30 days of deliveries for one webhook, with the answer and a "Send again" button. */
class DeliveriesRelationManager extends RelationManager
{
    protected static string $relationship = 'deliveries';

    protected static ?string $title = 'Deliveries';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextEntry::make('uuid')->label('ID')->copyable(),
            TextEntry::make('error')->placeholder('—'),
            TextEntry::make('payload')->label(__('Payload'))->fontFamily('mono')
                ->formatStateUsing(fn (WebhookDelivery $record) => json_encode($record->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            TextEntry::make('response_body')->label(__('Answer'))->fontFamily('mono')->placeholder('—'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('event')->badge()->color('gray'),
                TextColumn::make('status')->badge()->color(fn (string $state) => ['delivered' => 'success', 'failed' => 'danger'][$state] ?? 'warning'),
                TextColumn::make('response_status')->label('HTTP')->placeholder('—'),
                TextColumn::make('attempts')->label(__('Tries')),
                TextColumn::make('created_at')->label(__('Time'))->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(['queued' => 'queued', 'delivered' => 'delivered', 'failed' => 'failed'])])
            ->recordActions([
                ViewAction::make(),
                Action::make('resend')->label(__('Send again'))->icon('heroicon-o-arrow-path')->color('gray')
                    ->action(function (WebhookDelivery $record) {
                        app(WebhookDispatcher::class)->resend($record);
                        Notification::make()->title(__('Queued'))->success()->send();
                    }),
            ])
            ->defaultSort('id', 'desc');
    }
}
