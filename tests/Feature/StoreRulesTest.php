<?php

namespace Tests\Feature;

use App\Marketing\DefaultMarketing;
use App\Models\Automation;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\MessageTemplate;
use App\Models\Order;
use App\Models\Product;
use App\Models\Redirect;
use App\Models\Segment;
use App\Models\Ticket;
use App\Notifications\TicketReceived;
use App\Services\Checkout\Cart;
use App\Services\Checkout\CouponValidator;
use App\Services\Security\Captcha;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreRulesTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->product = Product::create(['name' => ['en' => 'Course'], 'status' => 'published', 'regular_price' => 1000]);
    }

    protected function checkoutData(array $extra = []): array
    {
        return $extra + ['name' => 'Karim', 'email' => 'karim@example.com', 'phone' => '01712345678', 'checkout_token' => Str::random(40)];
    }

    public function test_best_automatic_offer_applies_without_a_code_and_a_typed_code_replaces_it(): void
    {
        Coupon::create(['code' => 'auto-small', 'type' => 'percent', 'amount' => 10, 'auto_apply' => true]);
        Coupon::create(['code' => 'auto-big', 'type' => 'fixed', 'amount' => 300, 'auto_apply' => true, 'min_subtotal' => 900]);
        Coupon::create(['code' => 'auto-off', 'type' => 'percent', 'amount' => 90, 'auto_apply' => true, 'is_active' => false]);
        Coupon::create(['code' => 'typed', 'type' => 'percent', 'amount' => 5]);

        app(Cart::class)->add($this->product);
        $lines = app(Cart::class)->lines();
        $validator = app(CouponValidator::class);

        $auto = $validator->resolve(null, $lines);
        $this->assertSame('auto-big', $auto['coupon']->code);
        $this->assertSame(300.0, $auto['discount']);
        $this->assertTrue($auto['automatic']);

        $typed = $validator->resolve('TYPED', $lines);
        $this->assertSame('typed', $typed['coupon']->code);
        $this->assertSame(50.0, $typed['discount']);
    }

    public function test_checkout_order_gets_the_automatic_offer(): void
    {
        Coupon::create(['code' => 'eid', 'type' => 'percent', 'amount' => 20, 'auto_apply' => true]);
        $this->post(route('cart.add', $this->product->id));
        $this->post(route('checkout.store'), $this->checkoutData());

        $order = Order::latest('id')->firstOrFail();
        $this->assertEquals(800, (float) $order->total);
        $this->assertSame(1, $order->couponUsages()->count());
    }

    public function test_captcha_blocks_checkout_without_a_valid_token(): void
    {
        app(Settings::class)->setGroup('security', ['captcha_enabled' => true, 'turnstile_site_key' => 'site', 'turnstile_secret' => 'secret', 'captcha_forms' => ['checkout']]);
        Http::fake([Captcha::VERIFY_URL => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $this->assertStringContainsString('cf-turnstile', (string) captcha('checkout'));
        $this->assertSame('', (string) captcha('login'));

        $this->post(route('cart.add', $this->product->id));
        $this->post(route('checkout.store'), $this->checkoutData())->assertSessionHasErrors('captcha');
        $this->post(route('checkout.store'), $this->checkoutData(['cf-turnstile-response' => 'bad']))->assertSessionHasErrors('captcha');
        $this->post(route('checkout.store'), $this->checkoutData(['cf-turnstile-response' => 'good']))->assertSessionDoesntHaveErrors(['captcha', 'email']);
    }

    public function test_fraud_rules_refuse_throwaway_mail_and_too_many_unpaid_orders(): void
    {
        $this->post(route('cart.add', $this->product->id));
        $this->post(route('checkout.store'), $this->checkoutData(['email' => 'x@mailinator.com']))->assertSessionHasErrors('email');

        app(Settings::class)->set('security.max_unpaid_per_email_day', 2);
        Order::create(['status' => 'pending', 'total' => 10, 'customer_email' => 'karim@example.com']);
        Order::create(['status' => 'failed', 'total' => 10, 'customer_email' => 'karim@example.com']);
        $this->post(route('checkout.store'), $this->checkoutData())->assertSessionHasErrors('email');
    }

    public function test_checkout_fields_can_be_hidden_required_or_added(): void
    {
        app(Settings::class)->setGroup('checkout', [
            'field_phone' => 'hidden', 'field_district' => 'required',
            'custom_fields' => [['key' => 'company', 'label' => ['bn' => 'প্রতিষ্ঠান', 'en' => 'Company'], 'type' => 'text', 'required' => true]],
        ]);
        $names = array_column(checkout_fields(), 'name');
        $this->assertNotContains('phone', $names);
        $this->assertContains('fields[company]', $names);

        $this->product->update(['regular_price' => 0]);
        $this->post(route('cart.add', $this->product->id));
        $this->post(route('checkout.store'), $this->checkoutData(['phone' => null]))->assertSessionHasErrors(['district', 'fields.company']);
        $this->post(route('checkout.store'), $this->checkoutData(['phone' => null, 'district' => 'Dhaka', 'fields' => ['company' => 'Acme']]))->assertSessionHasNoErrors();
        $this->assertSame(['Company' => 'Acme'], Order::latest('id')->first()->meta['fields']);
    }

    public function test_staff_wording_replaces_email_text_and_sent_mail_is_logged(): void
    {
        EmailTemplate::create(['key' => 'ticket_received', 'subject' => ['en' => 'We got it, {name}'], 'intro' => ['en' => "Custom opening.\n\nSecond paragraph."], 'outro' => ['en' => 'Custom closing for {site}.']]);
        $user = $this->makeUser('customer');
        $user->update(['name' => 'Nila']);
        $ticket = Ticket::create(['user_id' => $user->id, 'name' => 'Nila', 'email' => $user->email, 'subject' => 'Help me', 'category' => Ticket::CATEGORIES[0], 'status' => 'open']);

        app()->setLocale('en');
        $user->notify(new TicketReceived($ticket));

        $log = EmailLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($user->email, $log->to);
        $this->assertSame('We got it, Nila', $log->subject);
        $this->assertSame('TicketReceived', $log->type);
        $this->assertSame('sent', $log->status);
    }

    public function test_default_marketing_is_installed_once_and_switched_off(): void
    {
        $this->assertGreaterThanOrEqual(10, MessageTemplate::count());
        $this->assertGreaterThanOrEqual(10, Segment::count());
        $this->assertGreaterThan(0, Automation::count());
        $this->assertSame(0, Automation::where('is_active', true)->count());

        $again = DefaultMarketing::install();
        $this->assertSame(['templates' => 0, 'segments' => 0, 'automations' => 0], $again);
        $this->assertTrue(Segment::where('name', 'Customers from the old site')->exists());
    }

    public function test_merge_categories_moves_products_and_redirects_old_links(): void
    {
        $edu = Category::create(['name' => ['en' => 'Education & Career']]);
        $courses = Category::create(['name' => ['en' => 'Courses'], 'parent_id' => $edu->id]);
        $online = Category::create(['name' => ['bn' => 'অনলাইন কোর্স']]);
        $ai = Category::create(['name' => ['bn' => 'AI ও অটোমেশন'], 'parent_id' => $online->id]);
        $empty = Category::create(['name' => ['bn' => 'ডিজিটাল ডাউনলোড']]);
        $other = Product::create(['name' => ['en' => 'AI kit'], 'status' => 'published', 'regular_price' => 10]);
        $this->product->categories()->attach($courses->id, ['is_primary' => true]);
        $other->categories()->attach($ai->id);
        $oldCoursesSlug = $courses->slug;

        $this->artisan('shebafile:merge-categories', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(5, Category::count());

        $this->artisan('shebafile:merge-categories')->assertSuccessful();

        $root = Category::where('slug', 'online-courses')->firstOrFail();
        $this->assertSame(['bn' => 'অনলাইন কোর্স', 'en' => 'Online Courses'], $root->name);
        $this->assertTrue($root->products()->whereKey($this->product->id)->exists());
        $this->assertTrue((bool) $root->products()->find($this->product->id)->pivot->is_primary);
        $aiNew = Category::where('slug', 'ai-automation')->firstOrFail();
        $this->assertSame($root->id, $aiNew->parent_id);
        $this->assertTrue($aiNew->products()->whereKey($other->id)->exists());
        $this->assertNull(Category::find($courses->id));
        $this->assertNull(Category::find($empty->id));
        $this->assertTrue(Redirect::where('from_path', Category::path($oldCoursesSlug))->exists());
    }
}
