<?php

namespace Tests\Feature;

use App\Models\Entitlement;
use App\Models\Order;
use App\Models\Product;
use App\Notifications\OrderDelivery;
use App\Notifications\ProductUpdated;
use App\Services\Checkout\PaymentService;
use App\Services\Delivery\DeliveryService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DeliveryTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('products/autocad-guide.pdf', 'PDF-CONTENT');
        Notification::fake();

        $this->product = Product::create([
            'name' => ['bn' => 'অটোক্যাড গাইড', 'en' => 'AutoCAD guide'],
            'status' => 'published',
            'regular_price' => 500,
            'download_limit' => 2,
            'download_expiry_days' => 30,
            'purchase_note' => ['bn' => 'ইনস্টল করার নিয়ম ফাইলে আছে', 'en' => 'Install steps are in the file'],
        ]);
        $this->product->files()->create(['name' => 'AutoCAD guide PDF', 'version' => '1.0', 'disk' => 'local', 'path' => 'products/autocad-guide.pdf']);
    }

    protected function order(array $attributes = [], ?Product $product = null, int $quantity = 1): Order
    {
        $product ??= $this->product;
        $order = Order::create($attributes + [
            'status' => 'pending',
            'total' => 500,
            'customer_name' => 'Karim Ahmed',
            'customer_email' => 'karim@example.com',
            'locale' => 'bn',
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'name' => t($product->name), 'quantity' => $quantity, 'unit_price' => 500, 'total' => 500 * $quantity,
        ]);

        return $order;
    }

    protected function pay(Order $order): Order
    {
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN1');

        return $order->fresh();
    }

    public function test_payment_gives_access_and_emails_the_download_link_once(): void
    {
        $order = $this->pay($this->order());

        $entitlement = $order->entitlements()->sole();
        $this->assertSame(2, $entitlement->download_limit);
        $this->assertTrue($entitlement->expires_at->between(now()->addDays(29), now()->addDays(31)));

        Notification::assertSentOnDemandTimes(OrderDelivery::class, 1);
        Notification::assertSentOnDemand(OrderDelivery::class, function (OrderDelivery $n, array $channels, AnonymousNotifiable $notifiable) use ($order) {
            $mail = $n->toMail($notifiable);

            return array_key_first($notifiable->routes['mail']) === 'karim@example.com'
                && $n->order->is($order)
                && str_contains($mail->actionUrl, '/order/'.$order->number.'/downloads')
                && str_contains($mail->actionUrl, 'signature=');
        });

        // Paying again (double callback) changes nothing.
        $this->pay($order);
        $this->assertSame(1, Entitlement::count());
        Notification::assertSentOnDemandTimes(OrderDelivery::class, 1);
    }

    public function test_thank_you_page_and_email_link_show_the_downloads(): void
    {
        $order = $this->pay($this->order());

        $this->get(route('order.received', ['order' => $order->number, 'key' => $order->order_key]))
            ->assertOk()->assertSee('AutoCAD guide PDF')->assertSee('/download/', false);

        $this->get(app(DeliveryService::class)->downloadsUrl($order))
            ->assertOk()->assertSee('AutoCAD guide PDF')->assertSee('noindex', false);
    }

    public function test_files_download_only_through_signed_links_within_the_limit(): void
    {
        $order = $this->pay($this->order());
        $entitlement = $order->entitlements()->sole();
        $file = $this->product->files()->sole();

        $this->get(route('download.file', [$entitlement, $file]))->assertForbidden(); // unsigned

        $url = $entitlement->fileUrl($file);
        $response = $this->get($url);
        $response->assertOk();
        $this->assertStringContainsString('autocad-guide.pdf', $response->headers->get('content-disposition'));
        $this->assertSame(1, $entitlement->fresh()->downloads_used);

        // Same person again within minutes (download manager / resume): not counted twice.
        $this->get($url)->assertOk();
        $this->assertSame(1, $entitlement->fresh()->downloads_used);
        $this->assertSame(2, $entitlement->logs()->count());

        $this->get($url, ['REMOTE_ADDR' => '10.0.0.9'])->assertOk();
        $this->assertSame(2, $entitlement->fresh()->downloads_used);

        // Limit of 2 reached.
        $this->get($url, ['REMOTE_ADDR' => '10.0.0.10'])->assertForbidden()->assertSee(__('delivery.blocked.limit'));
    }

    public function test_expired_link_lets_the_customer_ask_for_a_fresh_one(): void
    {
        $order = $this->pay($this->order());
        Notification::fake();

        $expired = URL::temporarySignedRoute('order.downloads', now()->subMinute(), ['order' => $order->number]);
        $this->get($expired)->assertOk()->assertSee(__('delivery.expired_title'))->assertDontSee('AutoCAD guide PDF');

        // Wrong e-mail: same answer, nothing sent.
        $this->post(route('order.downloads.resend', $order->number), ['email' => 'someone@else.com'])
            ->assertSessionHas('status', __('delivery.resent'));
        Notification::assertNothingSent();

        $this->post(route('order.downloads.resend', $order->number), ['email' => 'KARIM@example.com']);
        Notification::assertSentOnDemandTimes(OrderDelivery::class, 1);
    }

    public function test_refund_takes_access_away_and_completing_again_gives_it_back(): void
    {
        $order = $this->pay($this->order());
        $entitlement = $order->entitlements()->sole();
        $url = $entitlement->fileUrl($this->product->files()->sole());

        $order->update(['status' => 'refunded']);
        $this->assertSame('refunded', $entitlement->fresh()->revoke_reason);
        $this->get($url)->assertForbidden()->assertSee(__('delivery.blocked.revoked'));

        $order->update(['status' => 'completed']);
        $this->assertNull($entitlement->fresh()->revoked_at);
        $this->get($url)->assertOk();
        Notification::assertSentOnDemandTimes(OrderDelivery::class, 1); // no second e-mail
    }

    public function test_order_marked_paid_by_staff_is_delivered(): void
    {
        $order = $this->order();
        $order->update(['status' => 'completed']);

        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertSame(1, $order->entitlements()->count());
        Notification::assertSentOnDemandTimes(OrderDelivery::class, 1);
    }

    public function test_software_gets_one_license_per_unit_and_the_license_api_enforces_the_limit(): void
    {
        $software = Product::create([
            'type' => 'software', 'name' => ['en' => 'Invoice app'], 'status' => 'published', 'regular_price' => 900,
            'has_license' => true, 'license_activation_limit' => 1, 'sku' => 'INV-APP',
        ]);
        $order = $this->pay($this->order([], $software, quantity: 2));

        $licenses = $order->licenses()->get();
        $this->assertCount(2, $licenses);
        $this->assertMatchesRegularExpression('/^SF-([A-HJ-NP-Z2-9]{5}-){3}[A-HJ-NP-Z2-9]{5}$/', $licenses[0]->key);
        $key = $licenses[0]->key;

        $this->postJson('/api/v1/licenses/activate', ['key' => strtolower($key), 'instance' => 'Shop.example.com', 'product' => 'INV-APP'])
            ->assertOk()->assertJson(['success' => true, 'code' => 'activated', 'license' => ['activations_left' => 0]]);
        // Same site again is fine; a second site is over the limit.
        $this->postJson('/api/v1/licenses/activate', ['key' => $key, 'instance' => 'shop.example.com'])->assertOk();
        $this->postJson('/api/v1/licenses/activate', ['key' => $key, 'instance' => 'other.example.com'])
            ->assertStatus(409)->assertJson(['code' => 'activation_limit_reached']);
        $this->postJson('/api/v1/licenses/check', ['key' => $key, 'instance' => 'shop.example.com'])->assertOk()->assertJson(['code' => 'valid']);
        $this->postJson('/api/v1/licenses/check', ['key' => $key, 'product' => 'OTHER'])->assertNotFound();

        $this->postJson('/api/v1/licenses/deactivate', ['key' => $key, 'instance' => 'shop.example.com'])->assertOk();
        $this->postJson('/api/v1/licenses/activate', ['key' => $key, 'instance' => 'other.example.com'])->assertOk();

        // Refund revokes the keys.
        $order->update(['status' => 'refunded']);
        $this->postJson('/api/v1/licenses/check', ['key' => $key])->assertForbidden()->assertJson(['code' => 'revoked']);
        $this->postJson('/api/v1/licenses/check', ['key' => 'SF-NOPE'])->assertNotFound()->assertJson(['code' => 'invalid_key']);
    }

    public function test_a_license_revoked_by_staff_stays_revoked_when_the_order_is_completed_again(): void
    {
        $software = Product::create(['type' => 'software', 'name' => ['en' => 'App'], 'status' => 'published', 'regular_price' => 900, 'has_license' => true]);
        $order = $this->pay($this->order([], $software));
        $license = $order->licenses()->sole();
        $license->update(['status' => 'revoked', 'revoke_reason' => 'admin']);

        $order->update(['status' => 'cancelled']);
        $order->update(['status' => 'completed']);

        $this->assertSame('revoked', $license->fresh()->status);
    }

    public function test_bundle_gives_access_to_every_product_inside(): void
    {
        $other = Product::create(['name' => ['en' => 'Revit guide'], 'status' => 'published', 'regular_price' => 300]);
        $bundle = Product::create(['type' => 'bundle', 'name' => ['en' => 'CAD bundle'], 'status' => 'published', 'regular_price' => 700]);
        $bundle->bundleProducts()->attach([$this->product->id => ['sort' => 1], $other->id => ['sort' => 2]]);

        $order = $this->pay($this->order([], $bundle));

        $this->assertEqualsCanonicalizing([$bundle->id, $this->product->id, $other->id], $order->entitlements()->pluck('product_id')->all());
    }

    public function test_customer_account_shows_only_their_own_orders_downloads_and_licenses(): void
    {
        $customer = $this->makeUser('customer', ['email' => 'karim@example.com']);
        $order = $this->pay($this->order(['user_id' => $customer->id]));
        // A guest order with the same (verified) e-mail before the account existed also shows.
        $guestOrder = $this->pay($this->order());

        $this->actingAs($customer, 'web');
        $this->get(route('account.orders'))->assertOk()->assertSee($order->number)->assertSee($guestOrder->number);
        $this->get(route('account.orders.show', $order->number))->assertOk()->assertSee('AutoCAD guide PDF');
        $this->get(route('account.downloads'))->assertOk()->assertSee('AutoCAD guide PDF');
        $this->get(route('account.licenses'))->assertOk();

        $stranger = $this->makeUser('customer', ['email' => 'stranger@example.com']);
        $this->actingAs($stranger, 'web');
        $this->get(route('account.orders.show', $order->number))->assertNotFound();
        $this->get(route('account.downloads'))->assertOk()->assertDontSee('AutoCAD guide PDF');
    }

    public function test_unverified_account_does_not_see_guest_orders_with_its_e_mail(): void
    {
        $this->pay($this->order());
        $impostor = $this->makeUser('customer', ['email' => 'karim@example.com', 'email_verified_at' => null]);

        $this->assertSame(0, Entitlement::query()->ownedBy($impostor)->count());
    }

    public function test_old_shop_orders_get_access_without_any_e_mail(): void
    {
        $order = $this->order(['status' => 'completed', 'created_via' => 'import', 'paid_at' => now()->subYears(2)]);

        $this->artisan('shebafile:grant-access')->assertSuccessful();

        $entitlement = $order->entitlements()->sole();
        $this->assertSame('import', $entitlement->source);
        $this->assertTrue($entitlement->expires_at->isFuture()); // counted from today, not from 2 years ago
        Notification::assertNothingSent();

        $this->artisan('shebafile:grant-access')->assertSuccessful();
        $this->assertSame(1, Entitlement::count());
    }

    public function test_buyers_can_be_told_about_a_new_version(): void
    {
        $this->pay($this->order());
        $this->pay($this->order()); // same buyer twice → one e-mail
        $this->pay($this->order(['customer_email' => 'rahim@example.com']));
        $refunded = $this->pay($this->order(['customer_email' => 'gone@example.com']));
        $refunded->update(['status' => 'refunded']);

        $count = app(DeliveryService::class)->notifyUpdate($this->product, 'Now with layers chapter');

        $this->assertSame(2, $count);
        Notification::assertSentOnDemandTimes(ProductUpdated::class, 2);
    }
}
