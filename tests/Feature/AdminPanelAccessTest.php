<?php

namespace Tests\Feature;

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminPanelAccessTest extends TestCase
{
    public function test_guests_are_sent_to_the_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_customers_cannot_open_the_panel(): void
    {
        $this->actingAs($this->makeUser('customer'), 'admin')->get('/admin')->assertForbidden();
    }

    public function test_storefront_session_does_not_open_the_panel(): void
    {
        // An admin signed in on the storefront (e.g. with Google) must still pass the panel login + 2FA.
        $admin = $this->makeUser('admin');

        $this->actingAs($admin, 'web')->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_staff_without_two_factor_must_set_it_up(): void
    {
        $admin = $this->makeUser('admin');

        $response = $this->actingAs($admin, 'admin')->get('/admin');

        $response->assertRedirect();
        $this->assertStringContainsString('multi-factor', $response->headers->get('Location'));
    }

    public function test_staff_with_two_factor_can_open_the_panel(): void
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);

        $this->actingAs($admin, 'admin')->get('/admin')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/users')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/roles')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/settings/general')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/settings/language')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/settings/login')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/settings/mail')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/settings/features')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/currencies')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/blocklist-entries')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/activities')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/profile')->assertOk();
    }

    public function test_suspended_staff_are_locked_out(): void
    {
        $admin = $this->makeUser('admin', ['status' => User::STATUS_SUSPENDED]);
        $admin->toggleEmailAuthentication(true);

        $this->actingAs($admin, 'admin')->get('/admin')->assertForbidden();
    }

    public function test_roles_limit_what_staff_can_see(): void
    {
        $editor = $this->makeUser('content-editor');
        $editor->toggleEmailAuthentication(true);
        $this->actingAs($editor, 'admin');

        $this->get('/admin')->assertOk();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/roles')->assertForbidden();
        $this->get('/admin/settings/general')->assertForbidden();
        $this->assertFalse(UserResource::canViewAny());
        $this->assertFalse(RoleResource::canViewAny());
    }

    public function test_built_in_roles_have_the_expected_permissions(): void
    {
        $accountant = $this->makeUser('accountant');
        $support = $this->makeUser('support');
        $manager = $this->makeUser('manager');
        $admin = $this->makeUser('admin');

        $this->assertTrue($accountant->can('orders.refund'));
        $this->assertFalse($accountant->can('products.update'));
        $this->assertTrue($support->can('orders.resend_delivery'));
        $this->assertFalse($support->can('orders.refund'));
        $this->assertTrue($manager->can('marketing.send'));
        $this->assertFalse($manager->can('settings.manage'));
        $this->assertFalse($manager->can('roles.manage'));
        $this->assertTrue($admin->can('anything.at.all'));
    }

    public function test_admin_panel_is_english_by_default_with_the_dark_narrow_sidebar(): void
    {
        $admin = $this->makeUser('admin', ['locale' => 'bn']); // storefront language does not affect the admin
        $admin->toggleEmailAuthentication(true);

        $html = $this->actingAs($admin, 'admin')->get('/admin/users')->getContent();
        $this->assertMatchesRegularExpression('/<html\s+lang="en"/', $html);
        $this->assertStringContainsString('--sidebar-width: 15.5rem', $html);
        $this->assertStringContainsString('--sf-indigo: #1B1356', $html);
        // Full-height sidebar with the white logo and "ShebaFile Admin" under it; bell + profile menu in a top bar on the right.
        $this->assertStringContainsString('fi-body-has-topbar', $html);
        $this->assertStringContainsString('fi-topbar-end', $html);
        $this->assertStringContainsString('fi-user-menu', $html);
        $this->assertStringContainsString('brand/shebafile-logo-white.webp', $html);
        $this->assertStringContainsString('ShebaFile Admin', $html);
    }

    public function test_admin_panel_uses_the_staff_language(): void
    {
        $admin = $this->makeUser('admin', ['admin_locale' => 'en', 'locale' => 'bn']);
        $admin->toggleEmailAuthentication(true);

        $html = $this->actingAs($admin, 'admin')->get('/admin/users')->getContent();
        $this->assertMatchesRegularExpression('/<html\s+lang="en"/', $html);

        $admin->update(['admin_locale' => 'bn']);
        $html = $this->actingAs($admin, 'admin')->get('/admin/users')->getContent();
        $this->assertMatchesRegularExpression('/<html\s+lang="bn"/', $html);
        $this->assertStringNotContainsString('Hind Siliguri', $html);
        // Same type as the storefront.
        $this->assertStringContainsString('Plus Jakarta Sans', $html);
        $this->assertStringContainsString('/store/fonts/fonts.css', $html); // self-hosted, no Google request
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
    }

    public function test_admin_email_sign_in_code_is_sent_at_once_even_with_a_database_queue(): void
    {
        config(['queue.default' => 'database']);
        Mail::fake();
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);

        Filament::setCurrentPanel('admin');
        $provider = collect(Filament::getMultiFactorAuthenticationProviders())
            ->first(fn ($p) => $p instanceof EmailAuthentication);

        $this->assertTrue($provider->sendCode($admin));
        $this->assertSame(0, DB::table('jobs')->count());
    }
}
