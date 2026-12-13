<?php

namespace App\Services\Auth;

use App\Models\BlocklistEntry;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;

/**
 * Google / Facebook sign-in.
 *
 * Credentials come from Admin → Settings → Login (not .env), so they are
 * pushed into config('services.*') right before Socialite is used.
 *
 * Account matching, in order:
 *  1. a linked social account (provider + provider user id) → that user
 *  2. a user with the same e-mail → link the provider to that user (auto-link)
 *  3. otherwise create a customer account; the e-mail counts as verified
 *     because Google and Facebook only hand out confirmed addresses.
 */
class SocialAuthService
{
    public function __construct(protected AccountProvisioner $accounts) {}

    public function providers(): array
    {
        return (array) config('shebafile.social_providers', []);
    }

    public function isEnabled(string $provider): bool
    {
        return in_array($provider, $this->providers(), true)
            && setting("auth.{$provider}_enabled")
            && setting("auth.{$provider}_client_id")
            && setting("auth.{$provider}_client_secret");
    }

    public function enabledProviders(): array
    {
        return array_values(array_filter($this->providers(), fn ($p) => $this->isEnabled($p)));
    }

    public function configure(string $provider): void
    {
        config(["services.{$provider}" => [
            'client_id' => setting("auth.{$provider}_client_id"),
            'client_secret' => setting("auth.{$provider}_client_secret"),
            'redirect' => route('social.callback', $provider),
        ]]);
    }

    public function driver(string $provider)
    {
        $this->configure($provider);
        $driver = Socialite::driver($provider);

        return $provider === 'facebook' ? $driver->scopes(['email']) : $driver;
    }

    /**
     * Find, link or create the user for a social profile.
     *
     * @throws RuntimeException with a translation key when sign-in must be refused
     */
    public function resolveUser(string $provider, SocialiteUser $profile, ?User $current = null): User
    {
        $providerId = (string) $profile->getId();
        $email = $profile->getEmail() ? $this->accounts->normalizeEmail($profile->getEmail()) : null;

        $linked = SocialAccount::query()->with('user')
            ->where('provider', $provider)->where('provider_user_id', $providerId)->first();

        // Already signed in: connect this Google / Facebook account to the signed-in account (its e-mail may differ),
        // instead of signing in to, or creating, another account.
        if ($current) {
            if ($linked?->user && $linked->user->isNot($current)) {
                throw new RuntimeException('account.social.linked_elsewhere');
            }
            $account = $linked ?? new SocialAccount(['provider' => $provider, 'provider_user_id' => $providerId]);
            $account->user()->associate($current);
            $this->updateLink($account, $profile);
            if (! $linked) {
                activity('auth')->performedOn($current)->causedBy($current)
                    ->withProperties(['provider' => $provider])->log('social_account_linked');
            }

            return $current;
        }

        if ($linked?->user) {
            $this->updateLink($linked, $profile);

            return $linked->user;
        }

        if (! $email) {
            throw new RuntimeException('account.social.no_email');
        }

        if (BlocklistEntry::blocks($email, request()->ip())) {
            throw new RuntimeException('account.blocked');
        }

        return DB::transaction(function () use ($provider, $profile, $providerId, $email) {
            $user = $this->accounts->findByEmail($email);

            if ($user && ! setting('auth.auto_link_social_accounts', true)) {
                throw new RuntimeException('account.social.failed');
            }

            if (! $user) {
                if (! setting('auth.registration_enabled', true)) {
                    throw new RuntimeException('account.register.disabled');
                }

                $user = $this->accounts->createCustomer($email, [
                    'name' => $profile->getName() ?: $profile->getNickname(),
                    'avatar' => $profile->getAvatar(),
                ], source: $provider, emailVerified: true);
            } elseif (! $user->hasVerifiedEmail()) {
                // The provider has confirmed the address, so the account now belongs to this person.
                // Its password was set by someone who never proved they own the e-mail
                // (account pre-hijacking), so drop it and any sessions it opened.
                $user->forceFill(['email_verified_at' => now(), 'password' => null, 'remember_token' => null])->save();
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
                }
            }

            $account = new SocialAccount(['provider' => $provider, 'provider_user_id' => $providerId]);
            $account->user()->associate($user);
            $this->updateLink($account, $profile);

            activity('auth')->performedOn($user)->causedBy($user)
                ->withProperties(['provider' => $provider])->log('social_account_linked');

            return $user;
        });
    }

    protected function updateLink(SocialAccount $account, SocialiteUser $profile): void
    {
        $account->fill([
            'email' => $profile->getEmail(),
            'name' => $profile->getName(),
            'avatar' => $profile->getAvatar(),
            'token' => $profile->token ?? null,
            'refresh_token' => $profile->refreshToken ?? null,
            'token_expires_at' => isset($profile->expiresIn) && $profile->expiresIn ? now()->addSeconds((int) $profile->expiresIn) : null,
        ])->save();
    }
}
