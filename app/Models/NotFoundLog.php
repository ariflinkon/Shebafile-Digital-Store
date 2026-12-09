<?php

namespace App\Models;

use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class NotFoundLog extends Model
{
    use MassPrunable;

    protected $fillable = ['path', 'hits', 'referer', 'last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    /** Forget pages nobody asked for in 90 days. */
    public function prunable()
    {
        return static::query()->where('last_seen_at', '<', now()->subDays(90));
    }
}
