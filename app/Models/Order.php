<?php

namespace App\Models;

use App\Notifications\OrderCancelled;
use App\Notifications\OrderFailed;
use App\Services\Affiliates\AffiliateService;
use App\Services\Delivery\DeliveryService;
use App\Services\GiftCards\GiftCardService;
use App\Services\Integrations\Payloads;
use App\Services\Tools\ToolService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An order. Amounts are BDT; customer details are a snapshot taken at checkout.
 * Statuses follow WooCommerce: pending, processing, completed, on_hold, cancelled, refunded, failed.
 */
class Order extends Model
{
    use LogsActivity, SoftDeletes;

    public const STATUSES = ['pending', 'processing', 'completed', 'on_hold', 'cancelled', 'refunded', 'failed'];

    /** Statuses that count as paid revenue. */
    public const PAID_STATUSES = ['processing', 'completed'];

    public const STATUS_COLORS = [
        'pending' => 'warning',
        'processing' => 'info',
        'completed' => 'success',
        'on_hold' => 'gray',
        'cancelled' => 'gray',
        'refunded' => 'danger',
        'failed' => 'danger',
    ];

    protected $fillable = [
        'number', 'order_key', 'checkout_token', 'user_id', 'status', 'currency', 'display_currency', 'exchange_rate',
        'subtotal', 'discount_total', 'gift_card_total', 'fee_total', 'tax_total', 'total', 'refunded_total', 'coupon_codes',
        'customer_name', 'customer_email', 'customer_phone', 'billing', 'customer_note', 'marketing_consent',
        'payment_method', 'payment_method_title', 'transaction_id', 'paid_at', 'completed_at', 'cancelled_at',
        'attribution', 'ip_address', 'user_agent', 'device_type', 'locale', 'created_via', 'legacy_id', 'meta',
    ];

    protected $attributes = ['status' => 'pending', 'currency' => 'BDT', 'created_via' => 'checkout'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'fee_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'refunded_total' => 'decimal:2',
            'gift_card_total' => 'decimal:2',
            'exchange_rate' => 'decimal:6',
            'coupon_codes' => 'array',
            'billing' => 'array',
            'attribution' => 'array',
            'meta' => 'array',
            'marketing_consent' => 'boolean',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // New orders get "SF" + a running number once the id is known (e.g. SF100042).
        static::creating(function (Order $order) {
            if (blank($order->number)) {
                $order->number = 'TMP-'.Str::random(24);
            }
            if (blank($order->order_key) && $order->created_via !== 'import') {
                $order->order_key = Str::random(32);
            }
        });
        static::created(function (Order $order) {
            if (str_starts_with($order->number, 'TMP-')) {
                $order->number = 'SF'.(100000 + $order->getKey());
                $order->saveQuietly();
            }
        });
        // Download rights follow the status (refund/cancel takes them away).
        static::updated(function (Order $order) {
            app(DeliveryService::class)->statusChanged($order);
            if ($order->wasChanged('status') && in_array($order->status, ['cancelled', 'failed', 'refunded'], true)) {
                app(GiftCardService::class)->orderVoided($order);
                app(AffiliateService::class)->orderVoided($order);
                if ($order->status !== 'failed') {
                    app(ToolService::class)->orderVoided($order);
                }
                if (in_array($order->status, ['refunded', 'cancelled'], true) && $order->created_via !== 'import') {
                    webhook('order.'.$order->status, fn () => Payloads::order($order));
                }
                // Cancelled / payment failed: tell the customer (queued), with a retry button for failed payments.
                if ($order->status !== 'refunded' && $order->created_via !== 'import' && filled($order->customer_email) && setting('general.order_status_emails', true)) {
                    Notification::route('mail', [$order->customer_email => $order->customer_name ?: $order->customer_email])
                        ->notify($order->status === 'failed' ? new OrderFailed($order) : new OrderCancelled($order));
                }
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class)->with('user:id,name')->latest();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    public function couponUsages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }

    /** Orders that can still be paid (pending, or failed and retried). */
    public function isPayable(): bool
    {
        return in_array($this->status, ['pending', 'failed'], true) && (float) $this->total > 0;
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->whereIn('status', self::PAID_STATUSES);
    }

    /** The customer's orders: by account, or by verified e-mail for guest orders placed before the account existed. */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('user_id', $user->getKey())
            ->when($user->hasVerifiedEmail(), fn (Builder $q) => $q
                ->orWhere(fn (Builder $q) => $q->whereNull('user_id')->where('customer_email', mb_strtolower($user->email)))));
    }

    public function isPaid(): bool
    {
        return in_array($this->status, self::PAID_STATUSES, true);
    }

    public static function statusOptions(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __("admin.orders.status.{$s}")])->all();
    }

    /** Add a note to the order history (internal unless $customerVisible). */
    public function addNote(string $note, ?User $by = null, bool $customerVisible = false, bool $system = false): OrderNote
    {
        return $this->notes()->create([
            'note' => $note,
            'user_id' => $by?->getKey(),
            'is_customer_visible' => $customerVisible,
            'is_system' => $system,
        ]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'total', 'refunded_total', 'customer_email'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('orders');
    }
}
