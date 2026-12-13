<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One-time unlock of a paid tool's details, valid for the tool's unlock hours (or for good when 0). */
class ToolUnlock extends Model
{
    /** full = the paid details; export = only PDF / Excel / Word exports (pay-per-export). */
    public const SCOPES = ['full', 'export'];

    protected $fillable = ['user_id', 'tool_id', 'order_id', 'scope', 'amount', 'expires_at', 'revoked_at'];

    protected $attributes = ['scope' => 'full'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function scopeFull(Builder $query): Builder
    {
        return $query->where('scope', 'full');
    }

    public function isCurrent(): bool
    {
        return ! $this->revoked_at && (! $this->expires_at || $this->expires_at->gt(now()));
    }
}
