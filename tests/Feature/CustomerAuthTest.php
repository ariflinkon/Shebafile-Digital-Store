<?php

namespace Tests\Feature;

use App\Models\BlocklistEntry;
use App\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\VerifyEmailNotification;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    public function test_registration_creates_customer_and_sends_verification(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Rahim', 'email' => 'Rahim@Example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'email_marketing_consent' => '1',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'rahim@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('customer'));
        $this->assertFalse($user->isStaff());
        $this->assertSame('register', $user->source);
        $this->assertTrue($user->email_marketing_consent);
        $this->assertNotNull($user->email_marketing_consent_at);
        $this->assertAuthenticatedAs($user, 'web');
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_unverified_customer_is_sent_to_verification_and_link_verifies(): void
    {
        $user = $this->makeUser(attributes: ['email_verified_at' => null]);

        $this->actingAs($user)->get('/account')->assertRedirect(route('verification.notice'));

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($url)->assertRedirect(route('account.dashboard'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_can_be_made_optional(): void
    {
        app(Settings::class)->setGroup('auth', ['require_email_verification' => false]);
        $user = $this->makeUser(attributes: ['email_verified_at' => null]);

        $this->actingAs($user)->get('/account')->assertOk();
    }

    public function test_registration_can_be_closed(): void
    {
        app(Settings::class)->setGroup('auth', ['registration_enabled' => false]);

        $this->post('/register', [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_blocklisted_email_domain_cannot_register(): void
    {
        BlocklistEntry::create(['type' => 'domain', 'value' => 'spam.test']);

        $this->post('/register', [
            'name' => 'X', 'email' => 'x@spam.test', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');
    }

    public function test_login_and_logout(): void
    {
        $user = $this->makeUser(attributes: ['email' => 'karim@example.com']);

        $this->post('/login', ['email' => 'KARIM@example.com', 'password' => 'password'])
            ->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'description' => 'login', 'subject_id' => $user->id]);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest('web');
    }

    public function test_wrong_password_fails_and_is_logged(): void
    {
        $this->makeUser(attributes: ['email' => 'karim@example.com']);

        $this->post('/login', ['email' => 'karim@example.com', 'password' => 'nope'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertDatabaseHas('activity_log', ['description' => 'login_failed']);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->makeUser(attributes: ['email' => 'karim@example.com']);

        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => 'karim@example.com', 'password' => 'nope']);
        }

        $this->post('/login', ['email' => 'karim@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_suspended_customer_cannot_sign_in(): void
    {
        $this->makeUser(attributes: ['email' => 'karim@example.com', 'status' => User::STATUS_SUSPENDED]);

        $this->post('/login', ['email' => 'karim@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_passwordless_account_gets_a_helpful_message(): void
    {
        $this->makeUser(attributes: ['email' => 'social@example.com', 'password' => null]);

        $this->post('/login', ['email' => 'social@example.com', 'password' => 'anything'])
            ->assertSessionHasErrors(['email' => __('account.login.no_password')]);
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();
        $user = $this->makeUser(attributes: ['email' => 'karim@example.com']);

        $this->post('/forgot-password', ['email' => 'karim@example.com'])->assertSessionHas('status');
        // Unknown e-mails get the same answer (no account discovery).
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class);

        $token = Password::broker()->createToken($user);
        $this->post('/reset-password', [
            'token' => $token, 'email' => 'karim@example.com',
            'password' => 'newpassword1', 'password_confirmation' => 'newpassword1',
        ])->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'karim@example.com', 'password' => 'newpassword1'])->assertRedirect(route('account.dashboard'));
    }

    public function test_profile_update_saves_preferences_and_consent(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put('/account/profile', [
            'name' => 'New Name', 'phone' => '+880 1711-000000', 'locale' => 'en', 'currency' => 'USD',
            'phone_marketing_consent' => '1',
        ])->assertRedirect(route('account.profile'))->assertCookie('sf_locale', 'en');

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame('en', $user->locale);
        $this->assertSame('USD', $user->currency);
        $this->assertTrue($user->phone_marketing_consent);
        $this->assertNotNull($user->phone_marketing_consent_at);
    }

    public function test_passwordless_customer_can_set_a_first_password(): void
    {
        $user = $this->makeUser(attributes: ['password' => null]);

        $this->actingAs($user)->put('/account/password', ['password' => 'firstpass1', 'password_confirmation' => 'firstpass1'])
            ->assertRedirect(route('account.profile'));

        $this->assertTrue($user->fresh()->hasPassword());
    }

    public function test_existing_password_is_required_to_change_it(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put('/account/password', ['password' => 'firstpass1', 'password_confirmation' => 'firstpass1'])
            ->assertSessionHasErrors('current_password');
    }
}
