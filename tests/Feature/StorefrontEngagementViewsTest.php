<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Page;
use App\Models\Popup;
use App\Models\Product;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Storefront views for waitlists, pre-orders, popups, social proof and the evergreen / custom HTML blocks. */
class StorefrontEngagementViewsTest extends TestCase
{
    public function test_coming_soon_product_page_shows_the_waitlist_instead_of_checkout(): void
    {
        $soon = Product::create(['name' => ['en' => 'Revit course'], 'status' => 'scheduled', 'published_at' => now()->addDays(5),
            'regular_price' => 1000, 'waitlist_enabled' => true]);
        $hidden = Product::create(['name' => ['en' => 'Secret'], 'status' => 'scheduled', 'published_at' => now()->addDays(5), 'regular_price' => 100]);

        $this->get('/product/'.$soon->slug.'?lang=en')->assertOk()
            ->assertSee(route('waitlist.store', $soon->slug), false)
            ->assertSee(__('store.product.notify_me', [], 'en'))
            ->assertDontSee(route('checkout.express', $soon->id), false)
            ->assertDontSee(route('cart.add', $soon->id), false);

        // Not on a waitlist and not live yet: still hidden from visitors.
        $this->get('/product/'.$hidden->slug)->assertNotFound();
    }

    public function test_pre_order_page_sells_now_and_offers_a_release_day_email(): void
    {
        $pre = Product::create(['name' => ['en' => 'Template pack'], 'status' => 'published', 'regular_price' => 500,
            'is_preorder' => true, 'available_at' => now()->addDays(10), 'waitlist_enabled' => true]);

        $this->get('/product/'.$pre->slug)->assertOk()
            ->assertSee(route('checkout.express', $pre->id), false)
            ->assertSee(route('waitlist.store', $pre->slug), false);
    }

    public function test_popups_survive_the_cache_and_render_on_the_page(): void
    {
        // A file store like production: objects are not unserialized from the cache (cache.serializable_classes).
        config(['cache.stores.test_file' => ['driver' => 'file', 'path' => storage_path('framework/testing/cache'), 'serializable_classes' => false],
            'cache.default' => 'test_file']);
        Cache::flush();
        $coupon = Coupon::create(['code' => 'eid20', 'type' => 'percent', 'amount' => 20, 'is_active' => true]);
        Popup::create(['name' => 'Offer', 'kind' => 'modal', 'trigger' => 'delay', 'trigger_value' => 3, 'is_active' => true,
            'title' => ['en' => 'Before you go'], 'coupon_id' => $coupon->id, 'pages' => ['all']]);
        app()->setLocale('en');

        $first = Popup::forRequest(Request::create('/shop'));
        $cached = Popup::forRequest(Request::create('/shop'));
        $this->assertCount(1, $cached);
        $this->assertSame($first, $cached);
        $this->assertSame('EID20', $cached[0]['coupon_code']);

        $this->get('/?lang=en')->assertOk()->assertSee('data-popup=', false)->assertSee('EID20');
        $this->get('/?lang=en')->assertOk()->assertSee('EID20'); // second view comes from the cache
        Cache::flush();
    }

    public function test_social_proof_toast_is_only_on_the_page_when_switched_on(): void
    {
        $this->get('/')->assertOk()->assertDontSee('data-social-proof', false);

        app(Settings::class)->set('features.social_proof', true);
        $this->get('/')->assertOk()->assertSee(route('social-proof'), false);
    }

    public function test_evergreen_countdown_and_custom_html_render(): void
    {
        Page::create(['title' => ['en' => 'Offer'], 'slug' => 'offer-test', 'template' => 'default', 'status' => 'published', 'blocks' => [
            ['type' => 'countdown', 'data' => ['heading' => ['en' => 'Ends soon'], 'mode' => 'evergreen', 'hours' => 24]],
            ['type' => 'custom_html', 'data' => ['html' => '<div id="cx">Hi</div>', 'css' => '#cx{color:red}', 'js' => 'window.cx=1']],
        ]]);

        $this->get('/offer-test')->assertOk()
            ->assertSee('data-evergreen="24"', false)
            ->assertSee('<div id="cx">Hi</div>', false)
            ->assertSee('<style>#cx{color:red}</style>', false)
            ->assertSee('<script>window.cx=1</script>', false);
    }

    public function test_price_tiers_custom_checkout_fields_and_automatic_offer(): void
    {
        $product = Product::create(['name' => ['en' => 'Theme'], 'status' => 'published', 'regular_price' => 1000]);
        $single = $product->variants()->create(['name' => ['en' => 'Single site'], 'regular_price' => 1000, 'is_default' => true, 'is_active' => true, 'sort' => 0]);
        $five = $product->variants()->create(['name' => ['en' => '5 sites'], 'regular_price' => 2500, 'activation_limit' => 5, 'is_active' => true, 'sort' => 1]);
        app(Settings::class)->set('checkout.custom_fields', [['key' => 'source', 'label' => ['en' => 'Where did you find us?'], 'type' => 'select', 'required' => true, 'options' => 'Facebook, Google']]);
        Coupon::create(['code' => 'auto10', 'description' => 'Ten off', 'type' => 'percent', 'amount' => 10, 'is_active' => true, 'auto_apply' => true]);

        $this->get('/product/'.$product->slug.'?lang=en')->assertOk()
            ->assertSee('data-tiers', false)
            ->assertSee('value="'.$single->id.'" data-variant-input', false)
            ->assertSee('5 sites')
            ->assertSee('name="fields[source]"', false); // required custom question also on the product-page checkout

        $this->post(route('cart.add', $product->id), ['variant' => $five->id])->assertRedirect();
        $this->get('/cart')->assertOk()->assertSee('5 sites')->assertSee(__('store.flow.offer_applied'))->assertDontSee(route('cart.coupon.remove'), false);
        $this->get('/checkout')->assertOk()->assertSee('Theme (5 sites)')->assertSee('name="fields[source]"', false);
    }
}
