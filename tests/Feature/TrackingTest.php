<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\TrackingSettings;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\TrackingEvent;
use App\Services\Checkout\PaymentService;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class TrackingTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::fake([
            'graph.facebook.com/*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'abc']),
            'www.google-analytics.com/*' => Http::response('', 204),
            'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK']),
        ]);

        app(Settings::class)->setGroup('tracking', [
            'fb_enabled' => true, 'fb_pixel_id' => '1234567890', 'fb_access_token' => 'fb-secret-token',
            'ga4_enabled' => true, 'ga4_measurement_id' => 'G-TEST123', 'ga4_api_secret' => 'ga-secret',
            'gads_id' => 'AW-555', 'gads_purchase_label' => 'abcLabel',
            'tiktok_enabled' => true, 'tiktok_pixel_id' => 'TTPIXEL', 'tiktok_access_token' => 'tt-secret',
        ]);

        $this->product = Product::create([
            'name' => ['bn' => 'এক্সেল টেমপ্লেট', 'en' => 'Excel template'], 'sku' => 'XL-1',
            'status' => 'published', 'regular_price' => 800, 'sale_price' => 600,
        ]);
    }

    protected function paidOrder(): Order
    {
        $order = Order::create([
            'status' => 'pending', 'total' => 600, 'customer_email' => 'Karim@Example.com', 'customer_phone' => '+8801712345678',
            'customer_name' => 'Karim Ahmed', 'meta' => ['tracking' => ['fbp' => 'fb.1.1700000000.111', 'ga_client_id' => '123.456', 'ip' => '103.1.1.1', 'consent' => true]],
        ]);
        $order->items()->create(['product_id' => $this->product->id, 'name' => 'Excel template', 'quantity' => 1, 'unit_price' => 600, 'total' => 600]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN1');

        return $order->fresh();
    }

    public function test_purchase_goes_to_every_server_api_once_with_the_shared_event_id(): void
    {
        $order = $this->paidOrder();
        $eventId = 'purchase-'.$order->number;

        Http::assertSent(function (HttpRequest $r) use ($eventId, $order) {
            if (! str_contains($r->url(), 'graph.facebook.com/v26.0/1234567890/events')) {
                return false;
            }
            $e = $r['data'][0];
            $e['custom_data'] = (array) $e['custom_data'];

            return $e['event_name'] === 'Purchase' && $e['event_id'] === $eventId && $e['action_source'] === 'website'
                && $e['user_data']['em'] === [hash('sha256', 'karim@example.com')]
                && $e['user_data']['ph'] === [hash('sha256', '8801712345678')]
                && $e['user_data']['fbp'] === 'fb.1.1700000000.111'
                && $e['custom_data']['value'] == 600 && $e['custom_data']['currency'] === 'BDT'
                && $e['custom_data']['content_ids'] === ['XL-1'] && $e['custom_data']['order_id'] === $order->number
                && $r['access_token'] === 'fb-secret-token';
        });
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'google-analytics.com/mp/collect')
            && $r['client_id'] === '123.456' && $r['events'][0]['name'] === 'purchase'
            && $r['events'][0]['params']['transaction_id'] === $order->number);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'business-api.tiktok.com')
            && $r->hasHeader('Access-Token', 'tt-secret') && $r['data'][0]['event'] === 'CompletePayment'
            && $r['data'][0]['event_id'] === $eventId);

        $this->assertSame(3, TrackingEvent::where('event', 'Purchase')->where('status', 'sent')->count());
        // Secrets never land in the log.
        $this->assertStringNotContainsString('fb-secret-token', TrackingEvent::pluck('payload')->toJson());

        // A second confirmation (double callback) sends nothing more.
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN1');
        $this->assertSame(3, TrackingEvent::where('event', 'Purchase')->count());
    }

    public function test_thank_you_page_fires_the_browser_purchase_once_with_the_same_event_id(): void
    {
        $order = $this->paidOrder();
        $url = route('order.received', ['order' => $order->number, 'key' => $order->order_key]);

        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString("fbq('track',\"Purchase\"", $html);
        $this->assertStringContainsString('"eventID":"purchase-'.$order->number.'"', $html);
        $this->assertStringContainsString('ttq.track("CompletePayment"', $html);
        $this->assertStringContainsString('"send_to":"AW-555/abcLabel"', $html);
        $this->assertStringContainsString("gtag('set', 'user_data'", $html);

        $this->assertStringNotContainsString('Purchase', $this->get($url)->getContent());
    }

    public function test_add_to_cart_is_sent_from_browser_and_server_but_not_twice_to_google(): void
    {
        $this->withUnencryptedCookie('_fbp', 'fb.1.1700000000.999')
            ->post(route('cart.add', $this->product->id).'?fbclid=CLICK123')->assertRedirect(route('cart'));

        $html = $this->get(route('cart'))->getContent();
        $this->assertStringContainsString("fbq('track',\"AddToCart\"", $html);
        $this->assertStringContainsString("gtag('event',\"add_to_cart\"", $html);

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com')
            && $r['data'][0]['event_name'] === 'AddToCart'
            && $r['data'][0]['user_data']['fbp'] === 'fb.1.1700000000.999'
            && str_ends_with($r['data'][0]['user_data']['fbc'], '.CLICK123'));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'google-analytics.com'));
    }

    public function test_switched_off_events_are_not_sent(): void
    {
        app(Settings::class)->setGroup('tracking', ['events' => ['Purchase']]);

        $this->post(route('cart.add', $this->product->id));

        Http::assertNothingSent();
        $this->assertStringNotContainsString('AddToCart', $this->get(route('cart'))->getContent());
    }

    public function test_with_consent_required_nothing_is_sent_until_the_visitor_accepts(): void
    {
        app(Settings::class)->setGroup('tracking', ['consent_required' => true]);

        $this->post(route('cart.add', $this->product->id));
        Http::assertNothingSent();
        $html = $this->get(route('cart'))->getContent();
        $this->assertStringContainsString("ad_storage:'denied'", $html);
        $this->assertStringContainsString('id="sf-consent"', $html);

        $this->withUnencryptedCookie('sf_consent', 'granted')->post(route('cart.add', $this->product->id));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com'));
        $this->assertStringContainsString("ad_storage:'granted'", $this->withUnencryptedCookie('sf_consent', 'granted')->get(route('cart'))->getContent());
    }

    public function test_registration_sends_complete_registration(): void
    {
        $this->post(route('register'), [
            'name' => 'Rahim', 'email' => 'rahim@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
        ]);

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com') && $r['data'][0]['event_name'] === 'CompleteRegistration');
    }

    public function test_product_feed(): void
    {
        $xml = $this->get(route('feeds.products', 'facebook'))->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

        $feed = simplexml_load_string($xml);
        $item = $feed->channel->item[0]->children('g', true);
        $this->assertSame('XL-1', (string) $item->id);
        $this->assertSame('এক্সেল টেমপ্লেট', (string) $item->title);
        $this->assertSame('800.00 BDT', (string) $item->price);
        $this->assertSame('600.00 BDT', (string) $item->sale_price);

        $en = simplexml_load_string($this->get(route('feeds.products', 'google').'?lang=en')->getContent());
        $this->assertSame('Excel template', (string) $en->channel->item[0]->children('g', true)->title);
    }

    public function test_admin_settings_keep_tokens_encrypted_and_log_renders(): void
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');
        $this->paidOrder();

        $this->get('/admin/settings/tracking')->assertOk()->assertDontSee('fb-secret-token');
        $this->get('/admin/tracking-events')->assertOk()->assertSee('Purchase');
        $this->get('/admin/tracking-events/'.TrackingEvent::first()->id)->assertOk();

        Livewire::test(TrackingSettings::class)->set('data.fb_access_token', 'new-token')->call('save')->assertHasNoErrors();
        $this->assertStringNotContainsString('new-token', Setting::where('key', 'tracking')->value('value'));
        $this->assertSame('new-token', setting('tracking.fb_access_token'));
        $this->assertSame('ga-secret', setting('tracking.ga4_api_secret')); // empty field keeps the old secret

        Livewire::test(TrackingSettings::class)->callAction(TestAction::make('sendTest')->schemaComponent('form-actions', schema: 'content'))->assertHasNoActionErrors();
        $this->assertSame(3, TrackingEvent::where('event_id', 'like', 'test-%')->count());
    }
}
