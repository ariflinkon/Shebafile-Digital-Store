<?php

namespace App\Services\Support;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\TicketReceived;
use App\Notifications\TicketReplied;
use App\Notifications\TicketWaiting;
use App\Services\Integrations\Payloads;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Opening, answering and closing tickets. Customers are e-mailed when staff reply;
 * the support inbox is e-mailed when a customer writes.
 */
class TicketService
{
    public const DISK = 'local';

    public const ATTACHMENT_RULES = ['file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf,txt,zip'];

    /** @param  UploadedFile[]  $files */
    public function open(array $data, ?User $user = null, array $files = []): Ticket
    {
        $ticket = DB::transaction(function () use ($data, $user, $files) {
            $orderId = null;
            if (filled($data['order_number'] ?? null)) {
                // Only link an order that belongs to the person writing.
                $orderId = Order::query()->where('number', trim($data['order_number']))
                    ->where(fn ($q) => $q->where('customer_email', mb_strtolower($user?->email ?? $data['email']))
                        ->when($user, fn ($q) => $q->orWhere('user_id', $user->id)))
                    ->value('id');
            }

            $ticket = Ticket::create([
                'user_id' => $user?->id,
                'name' => $user?->name ?? $data['name'],
                'email' => $user?->email ?? $data['email'],
                'subject' => trim($data['subject']),
                'category' => $data['category'] ?? 'other',
                'order_id' => $orderId,
                'product_id' => $data['product_id'] ?? null,
                'priority' => ($data['category'] ?? null) === 'payment' ? 'high' : 'normal',
                'locale' => app()->getLocale(),
            ]);
            $this->addMessage($ticket, 'customer', $data['message'], $user, $files);

            return $ticket;
        });

        Notification::route('mail', $ticket->email)->notify(new TicketReceived($ticket));
        $this->notifyStaff($ticket);
        webhook('ticket.created', fn () => Payloads::ticket($ticket));

        return $ticket;
    }

    /** A message from the customer (re-opens a closed ticket). */
    public function customerReply(Ticket $ticket, string $body, ?User $user = null, array $files = []): TicketMessage
    {
        $message = $this->addMessage($ticket, 'customer', $body, $user, $files);
        $ticket->update(['status' => 'open', 'last_reply_at' => now(), 'last_reply_by' => 'customer', 'closed_at' => null]);
        $this->notifyStaff($ticket);
        webhook('ticket.replied', fn () => Payloads::ticket($ticket));

        return $message;
    }

    /** Staff answer (e-mailed to the customer) or internal note (never shown to the customer). */
    public function staffReply(Ticket $ticket, string $body, User $staff, string $status = 'answered', bool $note = false, array $files = []): TicketMessage
    {
        $message = $this->addMessage($ticket, $note ? 'note' : 'staff', $body, $staff, $files);
        if (! $note) {
            $ticket->update([
                'status' => $status, 'last_reply_at' => now(), 'last_reply_by' => 'staff',
                'closed_at' => $status === 'closed' ? now() : null,
                'assigned_to' => $ticket->assigned_to ?? $staff->id,
            ]);
            Notification::route('mail', $ticket->email)->notify(new TicketReplied($ticket, $message));
        }

        return $message;
    }

    public function close(Ticket $ticket): void
    {
        $ticket->update(['status' => 'closed', 'closed_at' => now()]);
    }

    /** Close answered tickets the customer did not reply to within $days. */
    public function closeStale(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }

        return Ticket::query()->where('status', 'answered')->where('last_reply_at', '<', now()->subDays($days))
            ->update(['status' => 'closed', 'closed_at' => now(), 'updated_at' => now()]);
    }

    /** @param  UploadedFile[]  $files */
    protected function addMessage(Ticket $ticket, string $author, string $body, ?User $user, array $files): TicketMessage
    {
        $stored = [];
        foreach (array_slice(array_filter($files), 0, 3) as $file) {
            $name = Str::limit(preg_replace('/[^\w.\- ]+/u', '', $file->getClientOriginalName()) ?: 'file', 80, '');
            $stored[] = [
                'path' => $file->store('tickets/'.$ticket->id, self::DISK),
                'name' => $name,
                'size' => $file->getSize(),
            ];
        }

        return $ticket->messages()->create([
            'author' => $author,
            'user_id' => $user?->id,
            'body' => trim($body),
            'attachments' => $stored ?: null,
        ]);
    }

    protected function notifyStaff(Ticket $ticket): void
    {
        // Admin bell for everyone who answers tickets.
        $staff = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
            ->orWhereHas('roles.permissions', fn ($q) => $q->where('name', 'support.reply'))->get();
        if ($staff->isNotEmpty()) {
            FilamentNotification::make()->title('['.$ticket->number.'] '.$ticket->subject)->body($ticket->name.' · '.$ticket->email)
                ->icon('heroicon-o-lifebuoy')->iconColor('warning')
                ->actions([Action::make('open')->label('Open')->url(TicketResource::getUrl('view', ['record' => $ticket->id], panel: 'admin'))->markAsRead()])
                ->sendToDatabase($staff);
        }

        $inbox = setting('support.notify_email') ?: setting('general.support_email');
        if (filled($inbox)) {
            Notification::route('mail', $inbox)->notify(new TicketWaiting($ticket));
        }
    }

    /** Path of an attachment for download, or null if it is not there. */
    public static function attachmentPath(TicketMessage $message, int $index): ?array
    {
        $file = $message->attachments[$index] ?? null;

        return $file && Storage::disk(self::DISK)->exists($file['path']) ? $file : null;
    }
}
