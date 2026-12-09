<?php

namespace Tests\Feature;

use App\Jobs\SendMarketingMessage;
use App\Mail\MarketingEmail;
use App\Marketing\AutomationRunner;
use App\Marketing\CampaignSender;
use App\Marketing\Links;
use App\Models\AbandonedCart;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use App\Models\Order;
use App\Models\Product;
use App\Models\Segment;
use App\Models\User;
use App\Notifications\ConfirmSubscription;
use App\Services\Checkout\PaymentService;
use App\Support\Settings;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class MarketingTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        Http::fake([
            'bulksmsbd.net/*' => Http::response('{"response_code":202,"success_message":"SMS Submitted Successfully"}'),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.123']]]),
        ]);
        $this->travelTo(now()->setTime(12, 0)); // outside SMS quiet hours

        $this->product = Product::create([
            'name' => ['bn' => 'অটোক্যাড কোর্স', 'en' => 'AutoCAD course'], 'sku' => 'CAD-1',
            'status' => 'published', 'regular_price' => 1500,
        ]);
    }

    protected function emailTemplate(): MessageTemplate
    {
        return MessageTemplate::create([
            'name' => 'Cart reminder', 'channel' => 'email',
            'subject' => ['bn' => '{first_name}, আপনার কার্ট অপেক্ষা করছে', 'en' => '{first_name}, your cart is waiting'],
            'body' => ['bn' => 'হ্যালো {name}! [চেকআউট]({cart_url}) কুপন {coupon}', 'en' => 'Hi {name}! [Checkout]({cart_url}) coupon {coupon}'],
        ]);
    }

    protected function customer(array $attributes = []): User
    {
        return $this->makeUser('customer', $attributes + ['phone' => '+8801712345678', 'locale' => 'bn']);
    }

    protected function paidOrder(User $user, float $total = 1500): Order
    {
        $order = Order::create(['status' => 'pending', 'total' => $total, 'user_id' => $user->id, 'customer_email' => $user->email,
            'customer_name' => $user->name, 'attribution' => ['utm_campaign' => 'eid-offer']]);
        $order->items()->create(['product_id' => $this->product->id, 'name' => 'AutoCAD course', 'quantity' => 1, 'unit_price' => $total, 'total' => $total]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN'.$order->id);

        return $order->fresh();
    }

    public function test_checkout_details_are_captured_and_the_order_marks_the_cart_recovered(): void
    {
        $this->post(route('cart.add', $this->product->id));
        $this->postJson(route('checkout.capture'), ['email' => 'Rahim@Example.com', 'phone' => '01712345678', 'name' => 'Rahim', 'marketing_consent' => 1])
            ->assertNoContent();
        $this->postJson(route('checkout.capture'), ['email' => 'rahim@example.com', 'phone' => '01712345678', 'name' => 'Rahim Uddin'])->assertNoContent();

        $cart = AbandonedCart::sole();
        $this->assertSame('rahim@example.com', $cart->email);
        $this->assertSame('+8801712345678', $cart->phone);
        $this->assertSame('Rahim Uddin', $cart->name);
        $this->assertSame([['product_id' => $this->product->id, 'quantity' => 1]], $cart->lines);
        $this->assertSame('1500.00', $cart->value);

        $this->post(route('checkout.store'), [
            'name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01712345678', 'checkout_token' => str_repeat('c', 40), 'marketing_consent' => 1,
        ]);
        $order = Order::sole();
        $this->assertNotNull($cart->fresh()->recovered_at);
        $this->assertSame($order->id, $cart->fresh()->recovered_order_id);
        // One consent box covers e-mail, SMS and WhatsApp offers.
        $this->assertTrue($order->user->email_marketing_consent);
        $this->assertTrue($order->user->phone_marketing_consent);
    }

    public function test_abandoned_cart_automation_sends_once_with_tracked_links_and_the_link_refills_the_cart(): void
    {
        $user = $this->customer(['email' => 'rahim@example.com', 'name' => 'Rahim Uddin', 'email_marketing_consent' => true]);
        $cart = AbandonedCart::create(['token' => str_repeat('t', 40), 'user_id' => $user->id, 'email' => $user->email,
            'lines' => [['product_id' => $this->product->id, 'quantity' => 1]], 'value' => 1500, 'locale' => 'bn']);
        $automation = Automation::create(['name' => 'Cart 1h', 'trigger' => 'cart_abandoned', 'delay_minutes' => 60, 'channel' => 'email',
            'template_id' => $this->emailTemplate()->id, 'coupon_code' => 'BACK10', 'is_active' => true]);

        $this->assertSame([$automation->id => 0], app(AutomationRunner::class)->run()); // not an hour yet

        $this->travel(61)->minutes();
        $this->artisan('marketing:dispatch')->assertSuccessful();
        $this->artisan('marketing:dispatch')->assertSuccessful();

        $message = MarketingMessage::sole();
        $this->assertSame('sent', $message->status);
        $this->assertSame('rahim@example.com', $message->recipient);
        $this->assertSame('Rahim, আপনার কার্ট অপেক্ষা করছে', $message->subject_line);

        Mail::assertSent(MarketingEmail::class, function (MarketingEmail $mail) use ($message) {
            $click = Links::clickUrl($message, $mail->bodyHtml ? $this->firstLink($mail->bodyHtml) : '');

            return $mail->hasTo('rahim@example.com')
                && str_contains($mail->bodyHtml, 'হ্যালো Rahim Uddin!') && str_contains($mail->bodyHtml, 'BACK10')
                && str_contains($mail->bodyHtml, e(route('marketing.click', $message->token)))
                && str_contains(urldecode($mail->bodyHtml), 'utm_campaign=auto-cart_abandoned')
                && $mail->openPixel === route('marketing.open', $message->token)
                && str_contains((string) $mail->unsubscribeUrl, '/m/unsubscribe/')
                && $click !== '';
        });

        // Recover link: the cart comes back and the customer lands on checkout.
        $this->get(route('cart.recover', $cart->token))->assertRedirect(route('checkout'));
        $this->get(route('cart'))->assertSee('অটোক্যাড কোর্স');
    }

    protected function firstLink(string $html): string
    {
        preg_match('/href="([^"]+)"/', $html, $m);

        return html_entity_decode($m[1] ?? '');
    }

    public function test_open_pixel_and_signed_click_redirect(): void
    {
        $message = MarketingMessage::create(['channel' => 'email', 'recipient' => 'a@example.com', 'status' => 'sent']);
        $this->get(route('marketing.open', $message->token))->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->assertNotNull($message->fresh()->opened_at);

        $target = url('/shop?x=1');
        $this->get(Links::clickUrl($message, $target))->assertRedirect($target);
        $this->get(Links::clickUrl($message, $target))->assertRedirect($target);
        $this->assertSame(2, $message->fresh()->clicks);
        $this->assertNotNull($message->fresh()->clicked_at);

        // Changing the target breaks the signature: no open redirect.
        $forged = route('marketing.click', ['token' => $message->token, 'u' => 'https://evil.example', 's' => Links::signature($message->token, $target)]);
        $this->get($forged)->assertRedirect(route('home'));
    }

    public function test_unsubscribe_page_and_one_click(): void
    {
        $user = $this->customer(['email_marketing_consent' => true, 'phone_marketing_consent' => true]);
        $url = URL::signedRoute('marketing.unsubscribe', ['user' => $user->id, 'channel' => 'email']);

        $this->get($url)->assertOk()->assertSee($user->email);
        $this->get(route('marketing.unsubscribe', ['user' => $user->id, 'channel' => 'email']))->assertForbidden();

        // Gmail / Yahoo one-click: POST without a CSRF token.
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertFalse($user->fresh()->email_marketing_consent);
        $this->assertTrue($user->fresh()->phone_marketing_consent);

        $this->post(URL::signedRoute('marketing.unsubscribe', ['user' => $user->id, 'channel' => 'sms']), ['_token' => 'x'])->assertOk();
        $this->assertFalse($user->fresh()->phone_marketing_consent);
    }

    public function test_newsletter_double_opt_in(): void
    {
        $this->post(route('newsletter.subscribe'), ['email' => 'New@Example.com', 'name' => 'Nadia'])->assertSessionHas('status');
        $this->assertNull(User::query()->where('email', 'new@example.com')->first());

        $url = null;
        Notification::assertSentOnDemand(ConfirmSubscription::class, function (ConfirmSubscription $n, array $channels, object $notifiable) use (&$url) {
            $url = $n->url;

            return $notifiable->routes['mail'] === 'new@example.com';
        });

        $this->get($url)->assertOk();
        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertTrue($user->email_marketing_consent);
        $this->assertSame('newsletter', $user->source);
        $this->assertSame('Nadia', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('customer'));

        // Honeypot
        $this->post(route('newsletter.subscribe'), ['email' => 'bot@example.com', 'website' => 'spam'])->assertSessionHasErrors('website');
    }

    public function test_segments_and_email_campaign_only_reach_customers_who_agreed(): void
    {
        $buyer = $this->customer(['email_marketing_consent' => true]);
        $big = $this->customer(['email_marketing_consent' => true]);
        $noConsent = $this->customer(['email_marketing_consent' => false]);
        $other = $this->customer(['email_marketing_consent' => true]);
        $this->paidOrder($buyer, 500);
        $this->paidOrder($big, 3000);
        $this->paidOrder($noConsent, 3000);

        $segment = Segment::create(['name' => 'CAD buyers', 'rules' => [['type' => 'bought_product', 'value' => [$this->product->id]]]]);
        $this->assertEqualsCanonicalizing([$buyer->id, $big->id, $noConsent->id], $segment->users()->pluck('id')->all());

        $segment->update(['rules' => [...$segment->rules, ['type' => 'total_spent_gte', 'value' => 2000]]]);
        $this->assertEqualsCanonicalizing([$big->id, $noConsent->id], $segment->users()->pluck('id')->all());
        $segment->update(['match' => 'any', 'rules' => [['type' => 'total_spent_gte', 'value' => 2000], ['type' => 'no_order_in_days', 'value' => 30]]]);
        $this->assertContains($other->id, $segment->users()->pluck('id')->all());

        $segment->update(['match' => 'all', 'rules' => [['type' => 'bought_product', 'value' => [$this->product->id]]]]);
        $campaign = Campaign::create(['name' => 'Eid offer', 'channel' => 'email', 'template_id' => $this->emailTemplate()->id,
            'segment_id' => $segment->id, 'utm_campaign' => 'eid-offer']);

        $this->assertSame(2, app(CampaignSender::class)->start($campaign));
        $this->assertSame(0, app(CampaignSender::class)->start($campaign->fresh())); // nobody twice
        Mail::assertSent(MarketingEmail::class, 2);
        Mail::assertNotSent(MarketingEmail::class, fn ($m) => $m->hasTo($noConsent->email));

        $campaign->refresh();
        $this->assertSame('sent', $campaign->status);
        $this->assertSame(2, $campaign->recipients_count);
        $stats = $campaign->stats();
        $this->assertSame(2, $stats['sent']);
        $this->assertSame(3, $stats['orders']); // every paid order tagged utm_campaign=eid-offer
    }

    public function test_sms_campaign_uses_the_gateway_with_consent_only_and_respects_quiet_hours(): void
    {
        app(Settings::class)->setGroup('marketing', [
            'sms_enabled' => true, 'sms_provider' => 'bulksmsbd', 'sms_api_key' => 'KEY123', 'sms_sender_id' => '8809600000000',
            'sms_success_contains' => '202',
        ]);
        $yes = $this->customer(['phone_marketing_consent' => true, 'phone' => '+8801811111111']);
        $this->customer(['phone_marketing_consent' => false, 'phone' => '+8801922222222']);
        $template = MessageTemplate::create(['name' => 'SMS offer', 'channel' => 'sms', 'body' => ['bn' => '{site}: ২০% ছাড়, কোড {coupon}']]);
        $campaign = Campaign::create(['name' => 'Flash sale', 'channel' => 'sms', 'template_id' => $template->id, 'coupon_code' => 'FLASH20']);

        $this->assertSame(1, app(CampaignSender::class)->start($campaign));
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'http://bulksmsbd.net/api/smsapi')
            && $r['number'] === '8801811111111' && $r['api_key'] === 'KEY123' && str_contains($r['message'], 'FLASH20'));
        $this->assertSame('sent', MarketingMessage::sole()->status);
        $this->assertSame($yes->id, MarketingMessage::sole()->user_id);

        // 23:30 Dhaka: SMS waits until 09:00.
        $this->travelTo(now()->setTime(23, 30));
        $this->assertSame(9 * 3600 + 30 * 60, SendMarketingMessage::quietHoursLeft());
        $this->travelTo(now()->addDay()->setTime(9, 0));
        $this->assertSame(0, SendMarketingMessage::quietHoursLeft());
    }

    public function test_whatsapp_uses_the_approved_template_with_variables(): void
    {
        app(Settings::class)->setGroup('marketing', ['whatsapp_enabled' => true, 'whatsapp_phone_number_id' => '1098', 'whatsapp_token' => 'WA-TOKEN']);
        $user = $this->customer(['name' => 'Karim Ahmed', 'phone_marketing_consent' => true]);
        $template = MessageTemplate::create(['name' => 'WA', 'channel' => 'whatsapp', 'body' => ['bn' => 'ref'],
            'wa_template' => 'eid_offer', 'wa_language' => 'bn', 'wa_variables' => ['first_name', 'coupon']]);
        $campaign = Campaign::create(['name' => 'WA Eid', 'channel' => 'whatsapp', 'template_id' => $template->id, 'coupon_code' => 'EID']);

        app(CampaignSender::class)->start($campaign);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://graph.facebook.com/v26.0/1098/messages'
            && $r->hasHeader('Authorization', 'Bearer WA-TOKEN') && $r['to'] === '8801712345678'
            && $r['template']['name'] === 'eid_offer'
            && $r['template']['components'][0]['parameters'] === [['type' => 'text', 'text' => 'Karim'], ['type' => 'text', 'text' => 'EID']]);
        $message = MarketingMessage::sole();
        $this->assertSame('sent', $message->status);
        $this->assertSame('wamid.123', $message->provider_id);
        $this->assertSame($user->id, $message->user_id);
    }

    public function test_follow_up_after_purchase_only_for_the_chosen_product_and_never_for_old_orders(): void
    {
        $user = $this->customer(['email_marketing_consent' => true]);
        $other = Product::create(['name' => ['en' => 'Other'], 'status' => 'published', 'regular_price' => 100]);
        $automation = Automation::create(['name' => 'Review request', 'trigger' => 'order_paid', 'delay_minutes' => 3 * 1440, 'channel' => 'email',
            'template_id' => $this->emailTemplate()->id, 'conditions' => ['product_ids' => [$this->product->id]], 'is_active' => true]);

        $order = $this->paidOrder($user);
        $otherOrder = Order::create(['status' => 'pending', 'total' => 100, 'user_id' => $user->id, 'customer_email' => $user->email]);
        $otherOrder->items()->create(['product_id' => $other->id, 'name' => 'Other', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]);
        app(PaymentService::class)->markPaid($otherOrder, 'eps', 'EPS', 'TXN-O');

        $this->travel(3 * 1440 + 5)->minutes();
        $this->assertSame([$automation->id => 1], app(AutomationRunner::class)->run());
        $this->assertSame($order->id, MarketingMessage::sole()->subject_id);

        // Turning an automation on later does not mail old buyers.
        $this->travel(10)->days();
        $late = Automation::create(['name' => 'Late', 'trigger' => 'order_paid', 'delay_minutes' => 60, 'channel' => 'email',
            'template_id' => $automation->template_id, 'is_active' => true]);
        $this->assertSame(0, app(AutomationRunner::class)->runOne($late));
    }

    public function test_unpaid_order_reminder_skips_customers_who_paid_since_and_access_expiry_reminder(): void
    {
        $user = $this->customer();
        $automation = Automation::create(['name' => 'Pay reminder', 'trigger' => 'payment_pending', 'delay_minutes' => 30, 'channel' => 'email',
            'template_id' => $this->emailTemplate()->id, 'require_consent' => false, 'is_active' => true]);
        $unpaid = Order::create(['status' => 'pending', 'total' => 1500, 'user_id' => $user->id, 'customer_email' => $user->email, 'order_key' => 'k1']);
        $abandonedThenPaid = Order::create(['status' => 'failed', 'total' => 1500, 'customer_email' => 'other@example.com', 'order_key' => 'k2']);
        $this->travel(1)->minutes();
        Order::create(['status' => 'completed', 'total' => 1500, 'customer_email' => 'other@example.com']);

        $this->travel(31)->minutes();
        $this->assertSame(1, app(AutomationRunner::class)->runOne($automation));
        $this->assertSame($unpaid->id, MarketingMessage::sole()->subject_id);
        Mail::assertSent(MarketingEmail::class, fn ($m) => $m->hasTo($user->email));
        $this->assertNotSame($abandonedThenPaid->id, MarketingMessage::sole()->subject_id);

        // Access ending in 2 days → reminder 3 days before.
        $order = $this->paidOrder($this->customer(['email_marketing_consent' => true]));
        $entitlement = $order->entitlements()->sole();
        $entitlement->update(['expires_at' => now()->addDays(2)]);
        $expiry = Automation::create(['name' => 'Expiry', 'trigger' => 'access_expiring', 'delay_minutes' => 3 * 1440, 'channel' => 'email',
            'template_id' => $automation->template_id, 'is_active' => true]);
        $this->assertSame(1, app(AutomationRunner::class)->runOne($expiry));
        $this->assertSame(0, app(AutomationRunner::class)->runOne($expiry));
    }
}
