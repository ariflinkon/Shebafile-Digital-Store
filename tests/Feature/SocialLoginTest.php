<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Settings;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        app(Settings::class)->setGroup('auth', [
            'google_enabled' => true, 'google_client_id' => 'cid', 'google_client_secret' => 'secret',
        ]);
    }

    protected function fakeGoogleUser(string $id, ?string $email, string $name = 'Google User'): void
    {
        $profile = (new SocialiteUser)->map(['id' => $id, 'email' => $email, 'name' => $name, 'avatar' => 'https://example.com/a.png']);
        $profile->token = 'access-token';

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($profile);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_disabled_provider_is_refused(): void
    {
        app(Settings::class)->setGroup('auth', ['google_enabled' => false]);

        $this->get('/auth/google/redirect')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->get('/auth/twitter/redirect')->assertNotFound();
    }

    public function test_new_google_user_gets_a_verified_customer_account(): void
    {
        $this->fakeGoogleUser('g-1', 'New@Gmail.com', 'Nusrat');

        $this->get('/auth/google/callback')->assertRedirect(route('account.dashboard'));

        $user = User::where('email', 'new@gmail.com')->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue($user->hasRole('customer'));
        $this->assertFalse($user->hasPassword());
        $this->assertSame('google', $user->source);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
    }

    public function test_google_login_links_to_existing_account_with_same_email(): void
    {
        $existing = $this->makeUser(attributes: ['email' => 'karim@gmail.com']);
        $this->fakeGoogleUser('g-2', 'karim@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect(route('account.dashboard'));

        $this->assertSame(1, User::where('email', 'karim@gmail.com')->count());
        $this->assertAuthenticatedAs($existing, 'web');
        $this->assertTrue($existing->fresh()->hasPassword(), 'A verified account keeps its password');
        $this->assertSame(1, $existing->socialAccounts()->count());
    }

    public function test_linking_an_unverified_account_drops_the_unproven_password(): void
    {
        // Someone registered with this e-mail but never verified it.
        $squatted = $this->makeUser(attributes: ['email' => 'owner@gmail.com', 'email_verified_at' => null]);
        $this->fakeGoogleUser('g-3', 'owner@gmail.com');

        $this->get('/auth/google/callback');

        $squatted->refresh();
        $this->assertTrue($squatted->hasVerifiedEmail());
        $this->assertFalse($squatted->hasPassword());
    }

    public function test_returning_google_user_signs_in_to_linked_account(): void
    {
        $user = $this->makeUser(attributes: ['email' => 'old@gmail.com']);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-4']);
        // Even if the Google e-mail changed since, the linked account is used.
        $this->fakeGoogleUser('g-4', 'changed@gmail.com');

        $this->get('/auth/google/callback');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseMissing('users', ['email' => 'changed@gmail.com']);
    }

    public function test_profile_without_email_is_refused(): void
    {
        $this->fakeGoogleUser('g-5', null);

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_suspended_user_cannot_use_social_login(): void
    {
        $user = $this->makeUser(attributes: ['email' => 'sus@gmail.com', 'status' => User::STATUS_SUSPENDED]);
        $this->fakeGoogleUser('g-6', 'sus@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_signed_in_customer_links_google_to_their_own_account(): void
    {
        $user = $this->makeUser(attributes: ['email' => 'karim@example.com']);
        $this->fakeGoogleUser('g-7', 'karim.work@gmail.com');

        $this->actingAs($user)->get('/auth/google/callback')->assertRedirect(route('account.dashboard'))->assertSessionHas('status');

        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-7']);
        $this->assertDatabaseMissing('users', ['email' => 'karim.work@gmail.com']);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_google_account_of_another_customer_is_not_moved(): void
    {
        $owner = $this->makeUser(attributes: ['email' => 'owner@gmail.com']);
        SocialAccount::create(['user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'g-8']);
        $this->fakeGoogleUser('g-8', 'owner@gmail.com');

        $this->actingAs($this->makeUser())->get('/auth/google/callback')->assertRedirect(route('account.dashboard'))->assertSessionHasErrors('email');
        $this->assertDatabaseHas('social_accounts', ['user_id' => $owner->id, 'provider_user_id' => 'g-8']);
    }
}
