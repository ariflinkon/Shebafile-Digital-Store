<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * "When X happens, wait N minutes, then send template T on channel C."
 *   cart_abandoned  – checkout started (e-mail entered) but no order
 *   payment_pending – order placed, payment not finished / failed
 *   order_paid      – after purchase: follow-up, review request, upsell (optionally for some products)
 *   access_expiring – N minutes before download/course access ends
 *   win_back        – no purchase for N minutes (use days × 1440)
 */
class Automation extends Model
{
    public const TRIGGERS = ['cart_abandoned', 'payment_pending', 'order_paid', 'access_expiring', 'win_back'];

    protected $fillable = ['name', 'trigger', 'delay_minutes', 'channel', 'template_id', 'conditions', 'coupon_code', 'require_consent', 'is_active'];

    protected $attributes = ['delay_minutes' => 60, 'require_consent' => true, 'is_active' => false];

    protected function casts(): array
    {
        return ['conditions' => 'array', 'require_consent' => 'boolean', 'is_active' => 'boolean', 'delay_minutes' => 'integer'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'template_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MarketingMessage::class);
    }
}
