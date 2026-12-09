<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\MailSettings;
use App\Filament\Pages\Settings\OutreachSettings;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use App\Models\Entitlement;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderDelivery;
use App\Services\Checkout\Cart;
use App\Services\Orders\OrderAdminService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesToolsTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->admin = $this->makeUser('admin');
        Filament::setCurrentPanel('admin');
    }

    protected function tiered(): Product
    {
        $product = Product::create(['name' => ['en' => 'Theme', 'bn' => 'থিম'], 'status' => 'published', 'regular_price' => 1000]);
        $product->variants()->create(['name' => ['en' => 'Single site', 'bn' => 'এক সাইট'], 'regular_price' => 500, 'is_default' => true, 'is_active' => true, 'sku' => 'T-1']);
        $product->variants()->create(['name' => ['en' => 'Unlimited', 'bn' => 'আনলিমিটেড'], 'regular_price' => 2000, 'sale_price' => 1500, 'is_active' => true, 'sku' => 'T-U']);

        return $product->fresh();
    }

    public function test_cart_holds_one_tier_per_product_and_prices_from_the_tier(): void
    {
        $product = $this->tiered();
        [$single, $unlimited] = $product->variants()->orderBy('id')->get()->all();

        $this->assertSame(500.0, $product->fromPrice());
        $this->assertSame($single->id, $product->defaultVariant()->id);

        $this->post(route('cart.add', $product->id))->assertRedirect();
        $this->post(route('cart.add', $product->id), ['variant' => $unlimited->id])->assertRedirect();

        $lines = app(Cart::class)->lines();
        $this->assertCount(1, $lines);
        $this->assertSame($unlimited->id, $lines->first()->variant->id);
        $this->assertSame(1500.0, $lines->first()->unitPrice);
        $this->assertStringContainsString('Unlimited', $lines->first()->name('en'));

        $this->post(route('cart.add', $product->id), ['variant' => 999999])->assertNotFound();
    }

    public function test_variant_files_are_only_downloadable_by_buyers_of_that_tier(): void
    {
        $product = $this->tiered();
        [$single, $unlimited] = $product->variants()->orderBy('id')->get()->all();
        $shared = $product->files()->create(['name' => 'Docs', 'path' => 'products/docs.pdf', 'is_active' => true]);
        $pro = $product->files()->create(['name' => 'Pro pack', 'path' => 'products/pro.zip', 'is_active' => true, 'variant_id' => $unlimited->id]);

        $order = app(OrderAdminService::class)->createManual([
            'name' => 'Asha', 'email' => 'asha@example.com', 'paid' => true, 'payment_method' => 'bkash', 'send_email' => false,
            'items' => [['product_id' => $product->id, 'variant_id' => $single->id]],
        ], $this->admin);

        $entitlement = Entitlement::where('order_id', $order->id)->firstOrFail();
        $ids = $entitlement->files()->pluck('id')->all();
        $this->assertContains($shared->id, $ids);
        $this->assertNotContains($pro->id, $ids);
    }

    public function test_manual_order_creates_customer_marks_paid_and_can_skip_the_delivery_email(): void
    {
        $product = Product::create(['name' => ['en' => 'Ebook'], 'status' => 'published', 'regular_price' => 300]);

        $order = app(OrderAdminService::class)->createManual([
            'name' => 'Rahim', 'email' => 'Rahim@Example.com', 'phone' => '01712345678', 'paid' => true, 'payment_method' => 'bkash',
            'transaction_id' => 'BK123', 'send_email' => false, 'discount' => 50,
            'items' => [['product_id' => $product->id, 'unit_price' => 250]],
        ], $this->admin);

        $this->assertSame('admin', $order->created_via);
        $this->assertTrue($order->isPaid());
        $this->assertEquals(200, (float) $order->total);
        $this->assertSame('rahim@example.com', $order->user->email);
        $this->assertTrue(Entitlement::where('order_id', $order->id)->whereNull('revoked_at')->exists());
        Notification::assertNotSentTo($order->user, OrderDelivery::class);

        $sent = app(OrderAdminService::class)->createManual([
            'name' => 'Rahim', 'email' => 'rahim@example.com', 'paid' => true, 'payment_method' => 'cash',
            'items' => [['product_id' => $product->id]],
        ], $this->admin);
        $this->assertSame($order->user_id, $sent->user_id);
    }

    public function test_partial_refund_removes_access_only_to_chosen_items_and_full_refund_closes_the_order(): void
    {
        $a = Product::create(['name' => ['en' => 'A'], 'status' => 'published', 'regular_price' => 300]);
        $b = Product::create(['name' => ['en' => 'B'], 'status' => 'published', 'regular_price' => 700]);
        $order = app(OrderAdminService::class)->createManual([
            'name' => 'Nila', 'email' => 'nila@example.com', 'paid' => true, 'payment_method' => 'bkash', 'send_email' => false,
            'items' => [['product_id' => $a->id], ['product_id' => $b->id]],
        ], $this->admin);
        $itemA = $order->items->firstWhere('product_id', $a->id);

        $service = app(OrderAdminService::class);
        $order = $service->refund($order, 300, 'Wrong item', [$itemA->id], $this->admin);
        $this->assertEquals(300, (float) $order->refunded_total);
        $this->assertNotSame('refunded', $order->status);
        $this->assertNotNull(Entitlement::where('order_id', $order->id)->where('product_id', $a->id)->value('revoked_at'));
        $this->assertNull(Entitlement::where('order_id', $order->id)->where('product_id', $b->id)->value('revoked_at'));

        try {
            $service->refund($order, 701, 'Too much', [], $this->admin);
            $this->fail('Refund above the remaining amount was accepted.');
        } catch (ValidationException) {
        }

        $order = $service->refund($order, 700, 'Cancelled', [], $this->admin);
        $this->assertSame('refunded', $order->status);
        $this->assertSame(0, Entitlement::where('order_id', $order->id)->whereNull('revoked_at')->count());
    }

    public function test_custom_html_description_strips_scripts_and_handlers(): void
    {
        $product = Product::create(['name' => ['en' => 'X'], 'status' => 'published', 'regular_price' => 1,
            'description' => ['en' => '<p>Plain</p>'],
            'meta' => ['description_is_html' => true, 'description_html' => ['en' => '<div class="grid" onclick="steal()">Hi<script>alert(1)</script><a href="javascript:x()">l</a></div>']]]);

        $html = $product->descriptionHtml('en');
        $this->assertStringContainsString('<div class="grid"', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);

        $product->update(['meta' => []]);
        $this->assertStringContainsString('Plain', $product->fresh()->descriptionHtml('en'));
    }

    public function test_admin_menu_groups_channels_together_and_nests_children(): void
    {
        $this->assertSame('channels', MailSettings::getNavigationGroup());
        $this->assertSame('channels', OutreachSettings::getNavigationGroup());
        $this->assertSame('channels', SmsDeviceResource::getNavigationGroup());
        $this->assertNotNull(SmsDeviceResource::getNavigationParentItem());
        $this->assertSame('sales', OrderResource::getNavigationGroup());
        $this->assertSame('catalog', ProductResource::getNavigationGroup());

        $this->admin->toggleEmailAuthentication(true);
        $this->actingAs($this->admin, 'admin');
        $this->get('/admin')->assertOk()->assertSee(__('admin.nav.channels'));
    }
}
