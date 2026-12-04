<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\PaymentSettings;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCheckoutScreensTest extends TestCase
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

    public function test_screens_render(): void
    {
        $order = Order::create(['total' => 300, 'status' => 'pending']);
        $order->payments()->create(['gateway' => 'eps', 'merchant_transaction_id' => '2612041234500001', 'amount' => 300, 'status' => 'pending']);

        foreach (['/admin/coupons', '/admin/coupons/create', '/admin/settings/payments', '/admin/settings/checkout', "/admin/orders/{$order->id}"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/orders/{$order->id}")->assertSee('2612041234500001');
    }

    public function test_eps_secrets_are_stored_encrypted(): void
    {
        Livewire::test(PaymentSettings::class)
            ->set('data.eps_enabled', true)
            ->set('data.eps_mode', 'sandbox')
            ->set('data.eps_password', 'eps-password')
            ->set('data.eps_hash_key', 'eps-hash-key')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('data.eps_hash_key', null);

        $raw = Setting::where('key', 'payments')->value('value');
        $this->assertStringNotContainsString('eps-hash-key', $raw);
        $this->assertStringNotContainsString('eps-password', $raw);
        $this->assertSame('eps-hash-key', setting('payments.eps_hash_key'));
    }

    public function test_only_payment_managers_see_payment_settings(): void
    {
        $manager = $this->makeUser('manager');
        $manager->toggleEmailAuthentication(true);
        $this->actingAs($manager, 'admin');

        $this->get('/admin/settings/payments')->assertForbidden();
        $this->get('/admin/coupons')->assertOk();
    }

    public function test_admin_creates_a_coupon(): void
    {
        Livewire::test(CreateCoupon::class)
            ->fillForm(['code' => 'EID50', 'type' => 'fixed', 'amount' => 50, 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('eid50', Coupon::first()->code);
        $this->assertNotNull(Coupon::findByCode('Eid50'));
    }
}
