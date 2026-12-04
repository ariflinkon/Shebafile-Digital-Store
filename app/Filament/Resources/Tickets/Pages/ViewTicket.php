<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\Support\TicketService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One ticket: the conversation, reply (e-mailed to the customer), internal note, assign, close. */
class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->number;
    }

    protected function canReply(): bool
    {
        return (bool) auth('admin')->user()?->can('support.reply');
    }

    protected function getHeaderActions(): array
    {
        $tickets = app(TicketService::class);

        return [
            Action::make('reply')->label(__('Reply'))->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn () => $this->canReply())
                ->modalWidth('2xl')
                ->schema([
                    Textarea::make('body')->label(__('Your reply'))->required()->rows(8)->maxLength(10000)
                        ->helperText(__('E-mailed to the customer. Write in their language.')),
                    Radio::make('status')->label(__('Then mark the ticket as'))->inline()->default('answered')
                        ->options(['answered' => __('admin.tickets.statuses.answered'), 'on_hold' => __('admin.tickets.statuses.on_hold'), 'closed' => __('admin.tickets.statuses.closed')]),
                ])
                ->action(function (Ticket $record, array $data) use ($tickets) {
                    $tickets->staffReply($record, $data['body'], auth('admin')->user(), $data['status']);
                    Notification::make()->title(__('Reply sent to :email', ['email' => $record->email]))->success()->send();
                }),
            Action::make('note')->label(__('Internal note'))->icon('heroicon-o-pencil-square')->color('gray')
                ->visible(fn () => $this->canReply())
                ->schema([Textarea::make('body')->label(__('Note for the team (the customer never sees it)'))->required()->rows(4)])
                ->action(fn (Ticket $record, array $data) => $tickets->staffReply($record, $data['body'], auth('admin')->user(), note: true)),
            ActionGroup::make([
                Action::make('assign')->label(__('Assign'))->icon('heroicon-o-user')
                    ->schema([Select::make('assigned_to')->label(__('Assigned to'))->options(TicketResource::staffOptions())->searchable()])
                    ->fillForm(fn (Ticket $record) => ['assigned_to' => $record->assigned_to])
                    ->action(fn (Ticket $record, array $data) => $record->update(['assigned_to' => $data['assigned_to']])),
                Action::make('priority')->label(__('Priority'))->icon('heroicon-o-flag')
                    ->schema([Radio::make('priority')->hiddenLabel()->options(TicketResource::options('priorities', Ticket::PRIORITIES))->required()])
                    ->fillForm(fn (Ticket $record) => ['priority' => $record->priority])
                    ->action(fn (Ticket $record, array $data) => $record->update(['priority' => $data['priority']])),
                Action::make('close')->label(__('Close ticket'))->icon('heroicon-o-check-circle')
                    ->visible(fn (Ticket $record) => $record->status !== 'closed')
                    ->action(fn (Ticket $record) => $tickets->close($record)),
                Action::make('reopen')->label(__('Re-open'))->icon('heroicon-o-arrow-path')
                    ->visible(fn (Ticket $record) => $record->status === 'closed')
                    ->action(fn (Ticket $record) => $record->update(['status' => 'open', 'closed_at' => null])),
            ])->visible(fn () => $this->canReply()),
        ];
    }

    /** Download a file the customer attached (private disk). */
    public function downloadAttachment(int $messageId, int $index): ?StreamedResponse
    {
        $message = TicketMessage::query()->where('ticket_id', $this->getRecord()->id)->find($messageId);
        $file = $message ? TicketService::attachmentPath($message, $index) : null;

        return $file ? Storage::disk(TicketService::DISK)->download($file['path'], $file['name']) : null;
    }
}
