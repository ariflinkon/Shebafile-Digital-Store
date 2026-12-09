<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketMessage extends Model
{
    protected $fillable = ['ticket_id', 'user_id', 'author', 'body', 'attachments'];

    protected $attributes = ['author' => 'customer'];

    protected function casts(): array
    {
        return ['attachments' => 'array'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFromStaff(): bool
    {
        return $this->author === 'staff';
    }

    /** Name shown in the conversation. Staff appear by first name only. */
    public function authorName(): string
    {
        return match ($this->author) {
            'staff', 'note' => trim(strtok((string) $this->user?->name, ' ') ?: '') ?: __('content.support.team'),
            default => $this->user?->name ?? $this->ticket?->name ?? __('reviews.customer'),
        };
    }
}
