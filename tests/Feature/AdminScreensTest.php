<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\AuthSettings;
use App\Filament\Pages\Settings\LocaleSettings;
use App\Filament\Resources\Currencies\Pages\EditCurrency;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Currency;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminScreensTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser('admin');
        $this->admin->toggleEmailAuthentication(true);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel('admin');
    }

    public function test_login_settings_store_secrets_encrypted_and_never_echo_them(): void
    {
        Livewire::test(AuthSettings::class)
            ->set('data.google_enabled', true)
            ->set('data.google_client_id', 'client-123')
            ->set('data.google_client_secret', 'very-secret')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('data.google_client_secret', null); // not sent back to the browser

        $this->assertStringNotContainsString('very-secret', Setting::where('key', 'auth')->value('value'));
        $this->assertSame('very-secret', setting('auth.google_client_secret'));
        $this->assertDatabaseHas('activity_log', ['description' => 'settings_updated']);

        // Saving again with the field left blank keeps the secret.
        Livewire::test(AuthSettings::class)->set('data.google_client_id', 'client-456')->call('save');
        $this->assertSame('very-secret', setting('auth.google_client_secret'));
        $this->assertSame('client-456', setting('auth.google_client_id'));
    }

    public function test_country_rules_are_edited_as_a_list(): void
    {
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(LocaleSettings::class)
            ->assertSet('data.country_rules_list.0.country', 'BD')
            ->set('data.country_rules_list', [
                ['country' => 'bd', 'locale' => 'bn', 'currency' => 'BDT'],
                ['country' => 'IN', 'locale' => 'en', 'currency' => 'BDT'],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['locale' => 'en', 'currency' => 'BDT'], setting('locale.country_rules')['IN']);
        $this->assertArrayHasKey('BD', setting('locale.country_rules'));

        $undoRepeaterFake();
    }

    public function test_exchange_rate_can_be_changed(): void
    {
        $usd = Currency::where('code', 'USD')->first();

        Livewire::test(EditCurrency::class, ['record' => $usd->getRouteKey()])
            ->set('data.rate', 125)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(125, $usd->fresh()->rate);
    }

    public function test_admin_creates_staff_user_with_role(): void
    {
        $support = Role::findByName('support', 'web');

        Livewire::test(CreateUser::class)
            ->set('data.name', 'Support Agent')
            ->set('data.email', 'Agent@ShebaFile.com')
            ->set('data.password', 'password123')
            ->set('data.status', 'active')
            ->set('data.roles', [(string) $support->id])
            ->call('create')
            ->assertHasNoErrors();

        $user = User::where('email', 'agent@shebafile.com')->firstOrFail();
        $this->assertTrue($user->hasRole('support'));
        $this->assertTrue($user->isStaff());
        $this->assertSame('admin', $user->source);
    }

    public function test_admin_cannot_remove_own_admin_role(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
            ->set('data.roles', [])
            ->call('save');

        $this->assertTrue($this->admin->fresh()->hasRole('admin'));
    }

    public function test_custom_role_with_permissions(): void
    {
        Livewire::test(CreateRole::class)
            ->set('data.name', 'sales-assistant')
            ->set('data.permission_groups.orders', ['orders.view', 'orders.export'])
            ->call('create')
            ->assertHasNoErrors();

        $role = Role::findByName('sales-assistant', 'web');
        $this->assertEqualsCanonicalizing(['orders.view', 'orders.export'], $role->permissions->pluck('name')->all());

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertSet('data.permission_groups.orders', ['orders.view', 'orders.export'])
            ->set('data.permission_groups.orders', ['orders.view'])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['orders.view'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_manager_cannot_edit_an_admin_account(): void
    {
        $manager = $this->makeUser('manager');
        $manager->givePermissionTo(['users.view', 'users.manage']);
        $manager->toggleEmailAuthentication(true);
        $this->actingAs($manager, 'admin');

        $this->get('/admin/users/'.$this->admin->id.'/edit')->assertForbidden();
    }
}
