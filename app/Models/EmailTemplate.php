<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Staff wording for one of the store's own e-mails. Empty fields keep the built-in text. */
class EmailTemplate extends Model
{
    protected $fillable = ['key', 'subject', 'greeting', 'intro', 'outro', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['subject' => 'array', 'greeting' => 'array', 'intro' => 'array', 'outro' => 'array', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('email_templates'));
        static::deleted(fn () => Cache::forget('email_templates'));
    }

    /** Plain arrays, so the file cache never holds models. */
    public static function active(string $key): ?array
    {
        $all = Cache::rememberForever('email_templates', fn () => static::query()->where('is_active', true)->get()
            ->mapWithKeys(fn (self $t) => [$t->key => $t->only(['subject', 'greeting', 'intro', 'outro'])])->all());

        return $all[$key] ?? null;
    }
}
