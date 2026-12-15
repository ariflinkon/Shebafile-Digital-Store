<?php

namespace App\Models;

use App\Services\Mail\EmailHtml;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Staff template for one of the store's own e-mails: changed wording (text mode) or a whole custom HTML body.
 * The HTML is made inbox-ready once when saved (classes inlined, script removed) into `compiled`; pre-inlined HTML
 * (JSON import/export) is only sanitised. Sending only fills placeholders in that copy.
 */
class EmailTemplate extends Model
{
    public const CACHE_KEY = 'email_templates.v2';

    protected $fillable = ['key', 'style', 'align', 'theme', 'html_mode', 'subject', 'preheader', 'greeting', 'intro', 'outro', 'html', 'compiled', 'size', 'is_active'];

    protected $attributes = ['is_active' => true, 'html_mode' => false, 'size' => 0];

    protected function casts(): array
    {
        return [
            'subject' => 'array', 'preheader' => 'array', 'greeting' => 'array', 'intro' => 'array', 'outro' => 'array',
            'html' => 'array', 'compiled' => 'array', 'html_mode' => 'boolean', 'is_active' => 'boolean', 'size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (EmailTemplate $template) {
            if ($template->isDirty('html') || ($template->html && ! $template->compiled)) {
                $template->compiled = collect((array) $template->html)
                    ->map(fn ($html) => EmailHtml::prepare($html))
                    ->filter()->all() ?: null;
            }
            $template->size = (int) collect((array) $template->compiled)->map(fn ($html) => EmailHtml::bytes($html))->max();
        });
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** Active templates as plain arrays (the file cache never holds models). Cleared on save, import and delete. */
    public static function active(string $key): ?array
    {
        $all = Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->where('is_active', true)->get()
            ->mapWithKeys(fn (self $t) => [$t->key => $t->only(['style', 'align', 'theme', 'html_mode', 'subject', 'preheader', 'greeting', 'intro', 'outro', 'compiled'])])->all());

        return $all[$key] ?? null;
    }

    /** Export / import shape: subject, preheader and the inbox-ready HTML (re-imports skip compiling). */
    public function toExport(): array
    {
        return array_filter([
            'key' => $this->key,
            'active' => $this->is_active,
            'style' => $this->style,
            'align' => $this->align,
            'theme' => $this->theme,
            'html_mode' => $this->html_mode,
            'subject' => $this->subject,
            'preheader' => $this->preheader,
            'greeting' => $this->greeting,
            'intro' => $this->intro,
            'outro' => $this->outro,
            'html' => $this->compiled ?: $this->html,
        ], fn ($v) => $v !== null && $v !== []);
    }
}
