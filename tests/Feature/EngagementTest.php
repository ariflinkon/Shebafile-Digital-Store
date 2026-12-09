<?php

namespace Tests\Feature;

use App\Filament\Resources\Popups\Pages\CreatePopup;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\Popup;
use App\Models\Product;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\OrderDelivery;
use App\Notifications\WaitlistAvailable;
use App\Services\Checkout\PaymentService;
use App\Support\Blocks\BlockResolver;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EngagementTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');

        $this->admin = $this->makeUser('admin');
        $this->admin->toggleEmailAuthentication(true);
        Filament::setCurrentPanel('admin');
    }

    protected function paidOrder(Product $product, array $attributes = []): Order
    {
        $order = Order::create($attributes + ['status' => 'pending', 'total' => 500, 'customer_name' => 'Karim Ahmed', 'customer_email' => 'karim@example.com', 'locale' => 'en']);
        $order->items()->create(['product_id' => $product->id, 'name' => t($product->name), 'quantity' => 1, 'unit_price' => 500, 'total' => 500]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN'.$order->id);

        return $order->fresh();
    }

    public function test_waitlist_for_a_coming_soon_product_gets_one_email_when_it_goes_live(): void
    {
        $product = Product::create(['name' => ['en' => 'Revit course'], 'status' => 'scheduled', 'published_at' => now()->addDays(3),
            'regular_price' => 1000, 'waitlist_enabled' => true]);
        $live = Product::create(['name' => ['en' => 'Live'], 'status' => 'published', 'regular_price' => 100, 'waitlist_enabled' => true]);

        $this->postJson('/waitlist/'.$product->slug, ['email' => 'A@Example.com', 'name' => 'Asha'])->assertOk()->assertJsonPath('message', __('waitlist.joined'));
        $this->postJson('/waitlist/'.$product->slug, ['email' => 'a@example.com'])->assertOk(); // no duplicate
        $this->postJson('/waitlist/'.$product->slug, ['email' => 'b@example.com', 'website' => 'spam'])->assertStatus(422);
        $this->postJson('/waitlist/'.$live->slug, ['email' => 'c@example.com'])->assertStatus(422);
        $this->assertSame(1, WaitlistEntry::query()->count());

        $this->artisan('shebafile:release-products')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travel(4)->days();
        $this->artisan('shebafile:release-products')->assertSuccessful();
        $this->artisan('shebafile:release-products')->assertSuccessful();
        Notification::assertSentOnDemandTimes(WaitlistAvailable::class, 1);
        $this->assertNotNull(WaitlistEntry::query()->sole()->notified_at);
    }

    public function test_pre_order_is_sold_now_and_delivered_on_release(): void
    {
        $product = Product::create(['name' => ['en' => 'Template pack'], 'status' => 'published', 'regular_price' => 500,
            'is_preorder' => true, 'available_at' => now()->addDays(2), 'waitlist_enabled' => true]);
        $file = $product->files()->create(['name' => 'Pack', 'disk' => 'local', 'path' => 'products/pack.zip']);
        Storage::disk('local')->put('products/pack.zip', 'ZIP');

        $this->assertTrue($product->acceptsWaitlist());
        $order = $this->paidOrder($product);
        $entitlement = Entitlement::query()->where('order_id', $order->id)->sole();
        $this->assertSame('preorder', $entitlement->blockReason());
        $this->get($entitlement->fileUrl($file))->assertForbidden();
        Notification::assertSentOnDemandTimes(OrderDelivery::class, 1);

        $this->travel(3)->days();
        $this->artisan('shebafile:release-products')->assertSuccessful();
        Notification::assertSentOnDemandTimes(OrderDelivery::class, 2);
        $this->assertFalse($product->fresh()->is_preorder);
        $this->assertNull($entitlement->fresh()->blockReason());
        $this->get($entitlement->fresh()->fileUrl($file))->assertOk();
    }

    public function test_social_proof_shows_only_real_recent_purchases_without_personal_details(): void
    {
        $product = Product::create(['name' => ['en' => 'AutoCAD kit', 'bn' => 'অটোক্যাড কিট'], 'status' => 'published', 'regular_price' => 500]);
        $this->getJson('/social-proof')->assertOk()->assertJson(['enabled' => false, 'items' => []]);

        app(Settings::class)->set('features.social_proof', true);
        $this->paidOrder($product, ['billing' => ['country' => 'BD', 'district' => 'sylhet'], 'customer_phone' => '01711000000']);
        $this->paidOrder($product, ['customer_name' => 'Imported Buyer', 'created_via' => 'import']);
        $this->travel(5)->minutes();

        $json = $this->getJson('/social-proof?lang=en')->assertOk()->json();
        $this->assertTrue($json['enabled']);
        $this->assertCount(1, $json['items']);
        $this->assertSame(['Karim', 'Sylhet', 'AutoCAD kit'], [$json['items'][0]['name'], $json['items'][0]['place'], $json['items'][0]['product']]);
        $body = json_encode($json);
        $this->assertStringNotContainsString('karim@example.com', $body);
        $this->assertStringNotContainsString('01711000000', $body);
        $this->assertStringNotContainsString('Ahmed', $body);
    }

    public function test_popups_are_managed_in_the_admin_and_matched_to_pages(): void
    {
        $this->actingAs($this->admin, 'admin');
        $coupon = Coupon::create(['code' => 'eid20', 'type' => 'percent', 'amount' => 20]);
        $this->get('/admin/popups')->assertOk();
        $this->get('/admin/popups/create')->assertOk();

        Livewire::test(CreatePopup::class)->fillForm([
            'name' => 'Exit offer', 'kind' => 'modal', 'trigger' => 'exit', 'is_active' => true,
            'title' => ['bn' => 'যাওয়ার আগে!', 'en' => 'Before you go!'], 'coupon_id' => $coupon->id, 'collect_email' => true,
            'pages' => ['all'], 'audience' => 'guests', 'devices' => 'all', 'frequency_days' => 7, 'priority' => 0,
        ])->call('create')->assertHasNoFormErrors();
        Popup::create(['name' => 'Bar', 'kind' => 'bar', 'is_active' => true, 'title' => ['en' => 'Free shipping'], 'pages' => ['blog']]);
        Popup::create(['name' => 'Old', 'kind' => 'modal', 'trigger' => 'delay', 'is_active' => true, 'title' => ['en' => 'Old'], 'ends_at' => now()->subDay()]);
        auth('admin')->logout();

        app()->setLocale('en');
        $request = Request::create('/shop', 'GET');
        $popups = Popup::forRequest($request);
        $this->assertSame(['Before you go!'], array_column($popups, 'title'));
        $this->assertSame('EID20', $popups[0]['coupon_code']);
        $this->assertSame('exit', $popups[0]['trigger']);
        $this->assertSame(route('newsletter.subscribe'), $popups[0]['subscribe_url']);

        $this->assertSame([], Popup::forRequest(Request::create('/checkout', 'GET')));
        $this->assertSame(['Free shipping', 'Before you go!'], array_column(Popup::forRequest(Request::create('/blog/hello', 'GET')), 'title'));

        // An ended coupon hides its popup.
        $coupon->update(['is_active' => false]);
        Cache::forget('popups.active');
        $this->assertSame([], Popup::forRequest($request));

        $popup = Popup::query()->where('name', 'Exit offer')->sole();
        $this->post('/popups/'.$popup->id.'/view')->assertNoContent();
        $this->post('/popups/'.$popup->id.'/signup')->assertNoContent();
        app(DeferredCallbackCollection::class)->invoke();
        $this->assertSame([1, 0, 1], [$popup->fresh()->views, $popup->fresh()->clicks, $popup->fresh()->signups]);
        $this->assertTrue($this->post('/popups/'.$popup->id.'/hack')->isClientError());
    }

    public function test_product_form_saves_links_bundle_contents_preorder_and_changelog(): void
    {
        $this->actingAs($this->admin, 'admin');
        $bundle = Product::create(['name' => ['en' => 'Bundle'], 'type' => 'bundle', 'status' => 'published', 'regular_price' => 900]);
        $a = Product::create(['name' => ['en' => 'A'], 'status' => 'published', 'regular_price' => 500]);
        $b = Product::create(['name' => ['en' => 'B'], 'status' => 'published', 'regular_price' => 500]);
        $file = $bundle->files()->create(['name' => 'Readme', 'external_url' => 'https://example.com/readme']);

        Livewire::test(EditProduct::class, ['record' => $bundle->getRouteKey()])
            ->assertSet('data.product_links', [])
            ->fillForm([
                'bundleProducts' => [$a->id, $b->id],
                'product_links' => [
                    ['type' => 'order_bump', 'related_product_id' => $a->id, 'special_price' => 199],
                    ['type' => 'related', 'related_product_id' => $b->id, 'special_price' => null],
                    ['type' => 'related', 'related_product_id' => $bundle->id],
                ],
                'is_preorder' => true, 'available_at' => now()->addWeek()->toDateTimeString(), 'waitlist_enabled' => true,
            ])
            ->call('save')->assertHasNoFormErrors();

        $bundle->refresh();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $bundle->bundleProducts()->pluck('products.id')->all());
        $this->assertEquals(199.0, (float) $bundle->relatedProducts('order_bump')->sole()->pivot->special_price);
        $this->assertSame([$b->id], $bundle->relatedProducts('related')->pluck('products.id')->all());
        $this->assertTrue($bundle->is_preorder);

        // Loading the form again shows the saved links.
        Livewire::test(EditProduct::class, ['record' => $bundle->getRouteKey()])
            ->assertSet('data.product_links', fn ($state) => count($state) === 2);

        $this->assertNull($file->fresh()->changelog);
    }

    public function test_membership_pass_gives_access_to_included_products_and_new_ones_nightly(): void
    {
        $category = Category::create(['name' => ['en' => 'Courses'], 'slug' => 'courses']);
        $inCat = Product::create(['name' => ['en' => 'Revit'], 'status' => 'published', 'regular_price' => 500]);
        $inCat->categories()->attach($category);
        $chosen = Product::create(['name' => ['en' => 'Excel'], 'status' => 'published', 'regular_price' => 500]);
        $other = Product::create(['name' => ['en' => 'Other'], 'status' => 'published', 'regular_price' => 500]);
        $pass = Product::create(['name' => ['en' => 'All-access'], 'type' => 'membership', 'status' => 'published', 'regular_price' => 3000,
            'access_type' => 'limited', 'access_days' => 365, 'meta' => ['membership_categories' => [$category->id]]]);
        $pass->bundleProducts()->attach($chosen->id, ['sort' => 0]);

        // Off by default: the pass cannot be added to the cart.
        $this->post('/cart/'.$pass->slug)->assertNotFound();
        app(Settings::class)->set('features.membership', true);
        $this->post('/cart/'.$pass->slug)->assertRedirect();

        $order = $this->paidOrder($pass);
        $products = Entitlement::query()->where('order_id', $order->id)->pluck('expires_at', 'product_id');
        $this->assertEqualsCanonicalizing([$pass->id, $inCat->id, $chosen->id], $products->keys()->all());
        $this->assertTrue($products->every(fn ($expires) => $expires !== null && now()->parse($expires)->isAfter(now()->addDays(364))));

        $new = Product::create(['name' => ['en' => 'New course'], 'status' => 'published', 'regular_price' => 500]);
        $new->categories()->attach($category);
        $this->artisan('shebafile:sync-memberships')->assertSuccessful();
        $this->assertTrue(Entitlement::query()->where('order_id', $order->id)->where('product_id', $new->id)->exists());
        $this->assertFalse(Entitlement::query()->where('order_id', $order->id)->where('product_id', $other->id)->exists());
    }

    public function test_evergreen_countdown_and_custom_html_blocks(): void
    {
        $blocks = app(BlockResolver::class)->resolve([
            ['type' => 'countdown', 'data' => ['heading' => ['en' => 'Offer'], 'mode' => 'evergreen', 'hours' => 48]],
            ['type' => 'countdown', 'data' => ['heading' => ['en' => 'Ended'], 'mode' => 'fixed', 'ends_at' => now()->subDay()->toDateTimeString()]],
            ['type' => 'custom_html', 'data' => ['html' => '<div id="x">Hi</div>', 'css' => '#x{color:red}', 'js' => '']],
            ['type' => 'custom_html', 'data' => ['html' => '', 'js' => '']],
        ], locale: 'en');

        $this->assertSame(['countdown', 'custom_html'], array_column($blocks, 'type'));
        $this->assertSame([48, 'evergreen', null], [$blocks[0]['data']['hours'], $blocks[0]['data']['mode'], $blocks[0]['data']['ends_at_iso']]);
        $this->assertSame('<div id="x">Hi</div>', $blocks[1]['data']['html']);
    }
}
