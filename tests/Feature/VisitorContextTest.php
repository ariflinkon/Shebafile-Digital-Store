<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveVisitorContext;
use App\Models\Product;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VisitorContextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // The home page lists this product, so its price shows the visitor's currency.
        Product::create(['name' => ['bn' => 'নমুনা', 'en' => 'Sample'], 'status' => 'published', 'regular_price' => 1250]);
    }

    public function test_bangladesh_visitors_get_bangla_and_taka(): void
    {
        $this->withHeader('CF-IPCountry', 'BD')->get('/')
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('৳১,২৫০');
    }

    public function test_visitors_outside_bangladesh_get_english_and_dollars(): void
    {
        // 1250 BDT at the seeded rate of 122 BDT per USD = $10.25
        $this->withHeader('CF-IPCountry', 'US')->get('/')
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('$10.25');
    }

    public function test_manual_switch_beats_geo_detection_and_is_remembered(): void
    {
        $this->withHeader('CF-IPCountry', 'BD')->get('/?lang=en&currency=USD')
            ->assertSee('<html lang="en">', false)
            ->assertSee('$10.25')
            ->assertCookie(ResolveVisitorContext::LOCALE_COOKIE, 'en')
            ->assertCookie(ResolveVisitorContext::CURRENCY_COOKIE, 'USD');

        $this->withHeader('CF-IPCountry', 'BD')
            ->withCookie(ResolveVisitorContext::LOCALE_COOKIE, 'en')
            ->withCookie(ResolveVisitorContext::CURRENCY_COOKIE, 'USD')
            ->get('/')
            ->assertSee('<html lang="en">', false)
            ->assertSee('$10.25');
    }

    public function test_switch_routes_set_cookies_and_redirect_only_to_this_site(): void
    {
        $this->get('/lang/en?to=/account')->assertRedirect('/account')->assertCookie(ResolveVisitorContext::LOCALE_COOKIE, 'en');
        $this->get('/currency/usd?to=https://evil.example/x')->assertRedirect('/')->assertCookie(ResolveVisitorContext::CURRENCY_COOKIE, 'USD');
        $this->get('/currency/xyz')->assertNotFound();
        $this->get('/lang/fr')->assertNotFound();
    }

    public function test_signed_in_customer_preference_is_used(): void
    {
        $user = $this->makeUser(attributes: ['locale' => 'en', 'currency' => 'USD']);

        $this->actingAs($user)->withHeader('CF-IPCountry', 'BD')->get('/')
            ->assertSee('<html lang="en">', false)
            ->assertSee('$10.25');
    }

    public function test_admin_country_rules_are_respected(): void
    {
        app(Settings::class)->setGroup('locale', [
            'country_rules' => ['BD' => ['locale' => 'bn', 'currency' => 'BDT'], 'IN' => ['locale' => 'en', 'currency' => 'BDT']],
        ]);

        $this->withHeader('CF-IPCountry', 'IN')->get('/')
            ->assertSee('<html lang="en">', false)
            ->assertSee('৳1,250');
    }

    public function test_ip_lookup_is_used_when_there_is_no_cdn_header_and_is_cached(): void
    {
        Http::fake(['ipwho.is/*' => Http::response(['country_code' => 'BD'])]);

        $this->get('/', ['REMOTE_ADDR' => '103.4.145.2'])->assertSee('<html lang="bn">', false);
        $this->get('/', ['REMOTE_ADDR' => '103.4.145.2'])->assertSee('<html lang="bn">', false);

        Http::assertSentCount(1);
    }

    public function test_bots_get_the_default_language_without_lookup(): void
    {
        Http::fake();

        $this->withHeaders(['User-Agent' => 'Googlebot/2.1', 'CF-IPCountry' => 'US'])->get('/')
            ->assertSee('<html lang="bn">', false);

        Http::assertNothingSent();
    }

    public function test_multi_currency_can_be_switched_off(): void
    {
        app(Settings::class)->setGroup('features', ['multi_currency' => false]);

        $this->withHeader('CF-IPCountry', 'US')->get('/')
            ->assertSee('<html lang="en">', false)
            ->assertSee('৳1,250');
    }
}
