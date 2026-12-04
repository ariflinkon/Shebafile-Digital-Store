<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SmsMessage extends Model
{
    use MassPrunable;

    public const STATUSES = ['queued', 'sending', 'sent', 'delivered', 'failed', 'cancelled'];

    /** SMS are for promotions and service notices only: never for sign-up or sign-in codes. */
    public const PRIORITY = ['transactional' => 5, 'marketing' => 9];

    protected $guarded = ['id'];

    protected $casts = [
        'send_after' => 'datetime',
        'skip_quiet_hours' => 'boolean',
        'expires_at' => 'datetime',
        'claimed_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'purchased_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(SmsDevice::class, 'sms_device_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    /** Finished messages are kept 180 days (reports), then removed. */
    public function prunable(): Builder
    {
        return static::query()->whereIn('status', ['sent', 'delivered', 'failed', 'cancelled'])->where('created_at', '<', now()->subDays(180));
    }

    /** Number of SMS parts: GSM-7 160/153, anything else (e.g. Bangla) 70/67. */
    public static function partsFor(string $body): int
    {
        $unicode = preg_match('/[^\x{0020}-\x{007E}\n\r£¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ¤¡ÄÖÑÜ§¿äöñüà€\[\]{}\\\\^~|]/u', $body) === 1;
        $len = mb_strlen($body);
        [$single, $multi] = $unicode ? [70, 67] : [160, 153];

        return $len <= $single ? 1 : (int) ceil($len / $multi);
    }
}
