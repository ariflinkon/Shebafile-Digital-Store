<?php

namespace App\Models;

use App\Mail\Transports\ProviderChainTransport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One e-mail the site sent (or failed to send). Kept 90 days. */
class EmailLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = ['to', 'subject', 'type', 'mailer', 'status', 'error'];

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(90));
    }

    public static function record(string $to, ?string $subject, ?string $type, string $status = 'sent', ?string $error = null): void
    {
        try {
            static::query()->create([
                'to' => mb_substr($to, 0, 191),
                'subject' => $subject ? mb_substr($subject, 0, 255) : null,
                'type' => $type ? mb_substr(class_basename($type), 0, 80) : null,
                'mailer' => mb_substr((string) (ProviderChainTransport::$lastProvider
                    ? 'api:'.ProviderChainTransport::$lastProvider
                    : (setting('mail.driver') ?: config('mail.default'))), 0, 40),
                'status' => $status,
                'error' => $error ? mb_substr($error, 0, 2000) : null,
            ]);
        } catch (\Throwable) {
            // The log must never stop an e-mail.
        }
    }
}
