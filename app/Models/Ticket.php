<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Support ticket. Customers see it in their account, guests through a private link in the e-mail. */
class Ticket extends Model
{
    public const STATUSES = ['open', 'answered', 'on_hold', 'closed'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const CATEGORIES = ['order', 'download', 'license', 'payment', 'course', 'presale', 'other'];

    protected $fillable = ['user_id', 'name', 'email', 'subject', 'category', 'order_id', 'product_id', 'status', 'priority',
        'assigned_to', 'locale', 'last_reply_at', 'last_reply_by', 'closed_at'];

    protected $attributes = ['status' => 'open', 'priority' => 'normal', 'category' => 'other', 'last_reply_by' => 'customer'];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return ['last_reply_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket) {
            $ticket->email = mb_strtolower(trim($ticket->email));
            $ticket->access_token ??= Str::random(40);
            $ticket->last_reply_at ??= now();
            do {
                $ticket->number = 'T-'.random_int(100000, 999999);
            } while (static::query()->where('number', $ticket->number)->exists());
        });
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function scopeAwaitingStaff(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->chaperone('ticket')->orderBy('id');
    }

    /** Messages the customer may see (internal notes left out). */
    public function publicMessages(): HasMany
    {
        return $this->messages()->where('author', '!=', 'note');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Link that opens the ticket without signing in (sent only to the ticket's e-mail). */
    public function privateUrl(): string
    {
        return route('support.show', ['ticket' => $this->number, 'token' => $this->access_token]);
    }

    public function canBeSeenBy(?User $user, ?string $token): bool
    {
        if ($token !== null && hash_equals($this->access_token, $token)) {
            return true;
        }

        return $user !== null && ($this->user_id === $user->id || ($user->hasVerifiedEmail() && $this->email === mb_strtolower($user->email)));
    }
}
