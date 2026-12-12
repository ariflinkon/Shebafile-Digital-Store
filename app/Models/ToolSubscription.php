<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolSubscription extends Model
{
    protected $fillable = ['user_id', 'tool_id', 'tool_plan_id', 'order_id', 'months', 'amount', 'starts_at', 'ends_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'revoked_at' => 'datetime', 'amount' => 'decimal:2', 'months' => 'integer'];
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
        return $query->whereNull('revoked_at')->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }

    public function isCurrent(): bool
    {
        return ! $this->revoked_at && $this->starts_at->lte(now()) && $this->ends_at->gt(now());
    }
}
