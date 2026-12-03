<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;

/**
 * Creates customer accounts from any entry point (registration, Google/Facebook,
 * guest checkout, lead magnet) so every account gets the same role, consent
 * fields and locale. One e-mail = one account: callers look up by e-mail first.
 */
class AccountProvisioner
{
    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', $this->normalizeEmail($email))->first();
    }

    /**
     * @param  array{name?:string,password?:string|null,phone?:string|null,email_marketing_consent?:bool,phone_marketing_consent?:bool,avatar?:string|null}  $attributes
     */
    public function createCustomer(string $email, array $attributes, string $source, bool $emailVerified = false): User
    {
        return DB::transaction(function () use ($email, $attributes, $source, $emailVerified) {
            $email = $this->normalizeEmail($email);
            $visitor = visitor();

            $user = new User;
            $user->fill([
                'name' => $attributes['name'] ?? strstr($email, '@', true),
                'email' => $email,
                'password' => $attributes['password'] ?? null,
                'phone' => $attributes['phone'] ?? null,
                'avatar' => $attributes['avatar'] ?? null,
                'status' => User::STATUS_ACTIVE,
                'country' => $visitor->country,
                'source' => $source,
                'email_marketing_consent' => (bool) ($attributes['email_marketing_consent'] ?? false),
                'email_marketing_consent_at' => ! empty($attributes['email_marketing_consent']) ? now() : null,
                'phone_marketing_consent' => (bool) ($attributes['phone_marketing_consent'] ?? false),
                'phone_marketing_consent_at' => ! empty($attributes['phone_marketing_consent']) ? now() : null,
            ]);
            // Remember the language the customer signed up in, so e-mails match it.
            $user->locale = app()->getLocale();
            if ($emailVerified) {
                $user->email_verified_at = now();
            }
            $user->save();
            $user->assignRole('customer');

            event(new Registered($user));

            return $user;
        });
    }

    public function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }
}
