<?php

namespace App\Services\Security;

use App\Models\Order;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Simple checkout rules against card testing, fake orders and throw-away e-mail addresses (Admin → Settings → Security). */
class FraudGuard
{
    /** Common throw-away mailbox domains; staff can add more in the settings. */
    public const DISPOSABLE = [
        'mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'temp-mail.org', 'yopmail.com',
        'trashmail.com', 'getnada.com', 'sharklasers.com', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com',
        'fakeinbox.com', 'mintemail.com', 'emailondeck.com', 'mohmal.com', 'tempail.com', 'burnermail.io',
    ];

    public function check(string $email, ?string $ip): void
    {
        $email = Str::lower(trim($email));
        $domain = Str::after($email, '@');

        $blocked = collect(preg_split('/[\s,]+/', (string) setting('security.blocked_email_domains', '')))->filter()->map(fn ($d) => Str::lower(trim($d, " @\t")));
        if (setting('security.block_disposable_emails', true)) {
            $blocked = $blocked->merge(self::DISPOSABLE);
        }
        if ($blocked->contains($domain)) {
            throw ValidationException::withMessages(['email' => __('Please use your real e-mail address: your files are sent there.')]);
        }

        $perIp = (int) setting('security.max_orders_per_ip_hour', 10);
        if ($ip && $perIp > 0 && Order::query()->where('ip_address', $ip)->where('created_at', '>=', now()->subHour())->count() >= $perIp) {
            throw ValidationException::withMessages(['email' => __('Too many orders from your connection. Please wait a while or contact support.')]);
        }

        $unpaid = (int) setting('security.max_unpaid_per_email_day', 5);
        if ($unpaid > 0 && Order::query()->where('customer_email', $email)->whereIn('status', ['pending', 'failed', 'cancelled'])
            ->where('created_at', '>=', now()->subDay())->count() >= $unpaid) {
            throw ValidationException::withMessages(['email' => __('Too many unpaid orders for this e-mail today. Please pay an earlier order from your account or contact support.')]);
        }
    }
}
