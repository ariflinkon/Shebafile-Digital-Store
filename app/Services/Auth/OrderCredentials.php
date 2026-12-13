<?php

namespace App\Services\Auth;

use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;

/**
 * Sign-in details for accounts made at checkout. The customer's e-mail is the username and a simple password is
 * generated ("Sheba" + 6 digits). Only its hash is the password; the order keeps an encrypted copy so the thank-you
 * page and the order e-mail can show it until the customer chooses their own (then the copy is removed).
 */
class OrderCredentials
{
    public const META_KEY = 'login_password';

    /** Simple to type, meets Password::defaults() (8+ characters, letters and numbers), not guessable from the order. */
    public static function generate(): string
    {
        return 'Sheba'.random_int(100000, 999999);
    }

    public static function encrypt(string $password): string
    {
        return Crypt::encryptString($password);
    }

    /** The generated password, while it is still the account's password. */
    public function defaultPassword(Order $order): ?string
    {
        $user = $order->user;
        $sealed = ((array) $order->meta)[self::META_KEY] ?? null;
        if (! $user || ! $user->must_set_password || ! is_string($sealed) || ! $user->hasPassword()) {
            return null;
        }
        try {
            $password = Crypt::decryptString($sealed);
        } catch (DecryptException) {
            return null;
        }

        return Hash::check($password, $user->getAuthPassword()) ? $password : null;
    }

    /**
     * The order's customer may set a password from this link. On the thank-you page ($viaMail = false) only accounts
     * made by this checkout qualify; a link e-mailed to the address ($viaMail = true) also serves older accounts
     * that never had a password, because opening that e-mail proves the address.
     */
    public function canSetPassword(Order $order, bool $viaMail): bool
    {
        $user = $order->user;
        if (! $user || $user->status !== User::STATUS_ACTIVE || mb_strtolower($user->email) !== mb_strtolower((string) $order->customer_email)) {
            return false;
        }

        return $user->must_set_password || ($viaMail && ! $user->hasPassword());
    }

    /** Signed link to the "set your password" page of this order. */
    public function setPasswordUrl(Order $order, bool $viaMail = false): string
    {
        $days = max(1, (int) setting('delivery.order_link_days', 30));

        return URL::temporarySignedRoute('order.set-password', now()->addDays($days), array_filter([
            'order' => $order->number,
            'm' => $viaMail ? 1 : null,
        ]));
    }

    /** The customer chose a password: the generated one is no longer kept anywhere. */
    public function forget(User $user): void
    {
        Order::query()->where('user_id', $user->id)->where('meta', 'like', '%'.self::META_KEY.'%')->get()
            ->each(function (Order $order) {
                $meta = (array) $order->meta;
                unset($meta[self::META_KEY]);
                $order->forceFill(['meta' => $meta])->saveQuietly();
            });
    }
}
