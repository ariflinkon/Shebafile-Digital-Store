<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A time-limited pass to a paid tool: 1, 3 or 6 months, paid once (no auto-renewal). */
class ToolPlan extends Model
{
    public const MONTHS = [1, 3, 6];

    protected $fillable = ['tool_id', 'months', 'price', 'is_active'];

    protected function casts(): array
    {
        return ['months' => 'integer', 'price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }
}
