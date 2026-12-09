<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\DeliverySettings;
use App\Filament\Resources\Licenses\Pages\CreateLicense;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderDelivery;
use App\Notifications\ProductUpdated;
use App\Services\Checkout\PaymentService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDeliveryScreensTest extends TestCase
{
    protected User $admin;

    protected Order $order;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->admin = $this->makeUser('admin');
        $this->admin->toggleEmailAuthentication(true);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel('admin');

        $this->product = Product::create([
            'type' => 'software', 'name' => ['en' => 'Invoice app'], 'status' => 'published', 'regular_price' => 900,
            'has_license' => true, 'license_activation_limit' => 2, 'download_limit' => 3,
        ]);
        $this->order = Order::create(['status' => 'pending', 'total' => 900, 'customer_email' => 'karim@example.com', 'customer_name' => 'Karim']);
        $this->order->items()->create(['product_id' => $this->product->id, 'name' => 'Invoice app', 'quantity' => 1, 'unit_price' => 900, 'total' => 900]);
        app(PaymentService::class)->markPaid($this->order, 'eps', 'EPS', 'TXN1');
        $this->order->refresh();
    }

    public function test_screens_render(): void
    {
        $license = $this->order->licenses()->sole();

        foreach (['/admin/licenses', '/admin/licenses/create', "/admin/licenses/{$license->id}/edit", '/admin/settings/delivery',
            "/admin/products/{$this->product->id}/edit"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/orders/{$this->order->id}")->assertOk()->assertSee($license->key)->assertSee('0 / 3');
    }

    public function test_staff_can_resend_delivery_and_reset_downloads(): void
    {
        $this->order->entitlements()->update(['downloads_used' => 3]);

        Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])
            ->callAction('resendDelivery')
            ->assertHasNoActionErrors()
            ->callAction('resetDownloads', ['extend_days' => 10])
            ->assertHasNoActionErrors();

        Notification::assertSentOnDemandTimes(OrderDelivery::class, 2); // payment + resend
        $entitlement = $this->order->entitlements()->sole();
        $this->assertSame(0, $entitlement->downloads_used);
        $this->assertTrue($entitlement->expires_at->between(now()->addDays(9), now()->addDays(11)));
    }

    public function test_support_can_resend_but_content_editors_cannot(): void
    {
        $support = $this->makeUser('support');
        $support->toggleEmailAuthentication(true);
        $this->actingAs($support, 'admin');
        Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])->assertActionVisible('resendDelivery');
        $this->get('/admin/licenses')->assertOk();

        $editor = $this->makeUser('content-editor');
        $editor->toggleEmailAuthentication(true);
        $this->actingAs($editor, 'admin');
        $this->get('/admin/licenses')->assertForbidden();
    }

    public function test_staff_can_issue_a_license_by_hand(): void
    {
        $customer = $this->makeUser('customer', ['email' => 'rahim@example.com']);

        Livewire::test(CreateLicense::class)
            ->fillForm(['product_id' => $this->product->id, 'email' => 'Rahim@Example.com', 'activation_limit' => 5])
            ->call('create')
            ->assertHasNoFormErrors();

        $license = License::query()->where('email', 'rahim@example.com')->sole();
        $this->assertSame($customer->id, $license->user_id);
        $this->assertStringStartsWith('SF-', $license->key);
    }

    public function test_delivery_settings_save(): void
    {
        Livewire::test(DeliverySettings::class)
            ->set('data.order_link_days', '14')
            ->set('data.license_prefix', 'shf')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(14, setting('delivery.order_link_days'));
        $this->assertStringStartsWith('SHF-', License::generateKey());
    }

    public function test_notify_buyers_action(): void
    {
        Livewire::test(EditProduct::class, ['record' => $this->product->getRouteKey()])
            ->callAction('notifyBuyers', ['message' => 'Version 2 is out'])
            ->assertHasNoActionErrors();

        Notification::assertSentOnDemandTimes(ProductUpdated::class, 1);
    }
}
