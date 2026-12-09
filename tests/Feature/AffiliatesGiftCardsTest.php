<?php

namespace Tests\Feature;

use App\Filament\Resources\AffiliatePayouts\Pages\ManageAffiliatePayouts;
use App\Filament\Resources\Affiliates\Pages\ManageAffiliates;
use App\Filament\Resources\GiftCards\Pages\ManageGiftCards;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\AffiliateApproved;
use App\Notifications\AffiliatePaid;
use App\Notifications\GiftCardIssued;
use App\Services\Affiliates\AffiliateService;
use App\Services\Checkout\PaymentService;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AffiliatesGiftCardsTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        View::prependLocation(base_path('tests/Fixtures/views'));
        app(Settings::class)->setGroup('payments', [
            'eps_enabled' => true, 'eps_mode' => 'sandbox', 'eps_merchant_id' => 'm', 'eps_store_id' => 's',
            'eps_username' => 'shop@example.com', 'eps_password' => 'secret', 'eps_hash_key' => 'HASHKEY123=',
        ]);
        Http::fake([
            '*/v1/Auth/GetToken' => Http::response(['token' => 'jwt', 'expireDate' => now()->addHour()->toIso8601String()]),
            '*/v1/EPSEngine/InitializeEPS' => Http::response(['TransactionId' => 'g', 'RedirectURL' => 'https://sandboxpg.eps.com.bd/PG?data=abc']),
            '*/v1/EPSEngine/CheckMerchantTransactionStatus*' => fn (HttpRequest $r) => Http::response(['Status' => 'Pending']),
        ]);
        $this->product = Product::create(['name' => ['en' => 'AutoCAD course'], 'status' => 'published', 'regular_price' => 1000, 'sale_price' => 500]);
    }

    protected function checkout(Product $product, array $data = [], string $token = 'a'): TestResponse
    {
        $this->post(route('cart.add', $product->id));

        return $this->post(route('checkout.store'), $data + [
            'name' => 'Rina Akter', 'email' => 'rina@example.com', 'phone' => '01712345678', 'checkout_token' => str_repeat($token, 40),
        ]);
    }

    protected function pay(Order $order): Order
    {
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN'.$order->id);

        return $order->fresh();
    }

    protected function affiliate(string $code = 'karim'): Affiliate
    {
        $user = $this->makeUser('customer', ['name' => 'Karim Ahmed', 'email' => 'karim@example.com']);

        return Affiliate::create(['user_id' => $user->id, 'code' => $code, 'status' => 'active']);
    }

    protected function admin(): User
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        return $admin;
    }

    public function test_referral_link_commission_is_held_paid_and_clawed_back(): void
    {
        $affiliate = $this->affiliate();
        $this->get('/?ref=KARIM')->assertCookie(AffiliateService::COOKIE, 'karim');
        $this->get('/?ref=karim');
        $this->assertSame(1, $affiliate->fresh()->clicks);
        $this->get('/?ref=nobody')->assertCookieMissing(AffiliateService::COOKIE);

        $this->withCookie(AffiliateService::COOKIE, 'karim')->checkout($this->product);
        $order = $this->pay(Order::sole());
        $this->assertSame(['id' => $affiliate->id, 'source' => 'link'], $order->meta['affiliate']);

        $commission = AffiliateCommission::sole();
        $this->assertSame('pending', $commission->status);
        $this->assertEquals(50, $commission->amount); // 10% of the 500 paid
        $this->assertSame(0.0, $affiliate->balance());

        $this->assertSame(0, app(AffiliateService::class)->approveDue());
        $this->travel(15)->days();
        $this->assertSame(1, app(AffiliateService::class)->approveDue());
        $this->assertSame(50.0, $affiliate->balance());

        // Payout: needs the minimum and payout details.
        $this->assertThrows(fn () => app(AffiliateService::class)->requestPayout($affiliate), ValidationException::class);
        app(Settings::class)->setGroup('affiliates', ['min_payout' => 20]);
        $this->actingAs($affiliate->user)->post(route('affiliate.payout'))->assertSessionHasErrors('payout');
        $this->actingAs($affiliate->user)->put(route('affiliate.payout-details'), ['payout_method' => 'bkash', 'payout_account' => '01711111111'])->assertRedirect();
        $this->actingAs($affiliate->user)->post(route('affiliate.payout'))->assertSessionHasNoErrors();
        $this->actingAs($affiliate->user)->get(route('affiliate.dashboard'))->assertOk()->assertSee('?ref=karim')->assertSee('balance 50');

        $payout = $affiliate->payouts()->sole();
        $this->admin();
        Livewire::test(ManageAffiliatePayouts::class)
            ->callAction(TestAction::make('markPaid')->table($payout), ['reference' => 'BKASH-TRX-1'])->assertHasNoActionErrors();
        $this->assertSame('paid', $payout->fresh()->status);
        $this->assertSame('paid', $commission->fresh()->status);
        $this->assertSame(0.0, $affiliate->balance());
        Notification::assertSentTo($affiliate->user, AffiliatePaid::class);

        // Refund after the payout: taken back from the next one.
        $order->update(['status' => 'refunded']);
        $this->assertSame(-50.0, $affiliate->balance());
        $order->update(['status' => 'completed']);
        $order->update(['status' => 'refunded']);
        $this->assertSame(1, AffiliateCommission::query()->where('source', 'clawback')->count());
    }

    public function test_coupon_attribution_and_no_self_referral(): void
    {
        $affiliate = $this->affiliate();
        Coupon::create(['code' => 'KARIM10', 'type' => 'percent', 'amount' => 10, 'is_active' => true, 'affiliate_id' => $affiliate->id]);

        $this->post(route('cart.add', $this->product->id));
        $this->post(route('cart.coupon'), ['coupon' => 'KARIM10']);
        $this->checkout($this->product);
        $this->pay(Order::sole());
        $commission = AffiliateCommission::sole();
        $this->assertSame('coupon', $commission->source);
        $this->assertEquals(45, $commission->amount); // 10% of 450

        // The affiliate's own purchase earns nothing.
        $this->actingAs($affiliate->user)->withCookie(AffiliateService::COOKIE, 'karim')
            ->checkout($this->product, ['email' => 'karim@example.com'], 'b');
        $this->pay(Order::query()->latest('id')->first());
        $this->assertSame(1, AffiliateCommission::count());

        // Refund before payout: the commission is cancelled.
        Order::query()->oldest('id')->first()->update(['status' => 'refunded']);
        $this->assertSame('rejected', $commission->fresh()->status);
    }

    public function test_affiliate_application(): void
    {
        $user = $this->makeUser('customer');
        $this->actingAs($user)->get(route('affiliate.dashboard'))->assertOk()->assertSee('join new 10%');
        $this->actingAs($user)->post(route('affiliate.apply'), ['promotion_plan' => 'YouTube channel about AutoCAD'])->assertRedirect();
        $affiliate = Affiliate::sole();
        $this->assertSame('pending', $affiliate->status);

        $this->admin();
        Livewire::test(ManageAffiliates::class)->callAction(TestAction::make('approve')->table($affiliate))->assertHasNoActionErrors();
        $this->assertTrue($affiliate->fresh()->isActive());
        Notification::assertSentTo($user, AffiliateApproved::class);

        app(Settings::class)->setGroup('features', ['affiliates' => false]);
        $this->actingAs($user)->get(route('affiliate.dashboard'))->assertNotFound();
    }

    public function test_gift_card_is_bought_sent_and_spent(): void
    {
        $giftProduct = Product::create(['name' => ['en' => 'Gift card 1000'], 'type' => 'gift_card', 'status' => 'published', 'regular_price' => 1000]);
        $buyer = $this->makeUser('customer', ['email' => 'rina@example.com']);
        $this->actingAs($buyer)->checkout($giftProduct);
        $order = $this->pay(Order::sole());

        $card = GiftCard::sole();
        $this->assertEquals(1000, $card->balance);
        $this->assertSame($buyer->id, $card->purchaser_id);
        $this->assertSame(0, $order->entitlements()->count());
        Notification::assertSentOnDemand(GiftCardIssued::class, fn ($n, $c, $to) => $to->routes['mail'] === 'rina@example.com' && $n->forBuyer);

        // Commission is never paid on gift-card purchases; the buyer sends the card to a friend.
        $this->actingAs($buyer)->get(route('account.gift-cards'))->assertSee($card->code);
        $this->actingAs($buyer)->post(route('account.gift-cards.send', $card), ['email' => 'Friend@Example.com', 'message' => 'Happy Eid'])->assertRedirect();
        $this->assertSame('friend@example.com', $card->fresh()->recipient_email);
        Notification::assertSentOnDemand(GiftCardIssued::class, fn ($n, $c, $to) => $to->routes['mail'] === 'friend@example.com');

        // The friend pays a 500 order fully with the card.
        auth('web')->logout();
        $this->getJson(route('gift-card.balance', ['code' => strtolower(str_replace('-', '', $card->code))]))->assertJson(['valid' => true, 'balance' => 1000]);
        $this->post(route('cart.add', $this->product->id));
        $this->post(route('cart.gift-card'), ['gift_card' => 'nope'])->assertSessionHasErrors('gift_card');
        $this->post(route('cart.gift-card'), ['gift_card' => $card->code])->assertSessionHasNoErrors();
        $this->checkout($this->product, ['email' => 'friend@example.com'], 'c')->assertRedirect();
        $paid = Order::query()->latest('id')->first();
        $this->assertTrue($paid->isPaid());
        $this->assertSame('gift_card', $paid->payment_method);
        $this->assertEquals(500, $paid->gift_card_total);
        $this->assertEquals(0, $paid->total);
        $this->assertEquals(500, $card->fresh()->balance);

        // Next order: the card pays 500 of 1000, EPS the rest. If that order is cancelled, the 500 comes back.
        $course = Product::create(['name' => ['en' => 'Revit'], 'status' => 'published', 'regular_price' => 1000]);
        $this->post(route('cart.gift-card'), ['gift_card' => $card->code]);
        $this->checkout($course, ['email' => 'friend@example.com'], 'd')->assertRedirect('https://sandboxpg.eps.com.bd/PG?data=abc');
        $open = Order::query()->latest('id')->first();
        $this->assertEquals(500, $open->total);
        $this->assertEquals(0, $card->fresh()->balance);
        $open->update(['status' => 'cancelled']);
        $this->assertEquals(500, $card->fresh()->balance);

        // Expired card.
        $card->update(['expires_at' => now()->subDay()]);
        $this->post(route('cart.gift-card'), ['gift_card' => $card->code])->assertSessionHasErrors(['gift_card' => __('checkout.gift_card.expired')]);
    }

    public function test_admin_screens_and_manual_gift_card(): void
    {
        $affiliate = $this->affiliate();
        $affiliate->commissions()->create(['amount' => 100, 'status' => 'approved', 'source' => 'manual']);
        $card = GiftCard::create(['initial_value' => 300]);
        $this->admin();

        foreach (['/admin/affiliates', '/admin/affiliate-commissions', '/admin/affiliate-payouts', '/admin/gift-cards',
            '/admin/settings/affiliates', '/admin/settings/gift-cards', '/admin/coupons/create'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/affiliates')->assertSee('karim')->assertSee('100');

        Livewire::test(ManageGiftCards::class)
            ->callAction('create', ['initial_value' => 250, 'recipient_email' => 'winner@example.com', 'sender_name' => 'ShebaFile'])
            ->assertHasNoActionErrors();
        Notification::assertSentOnDemand(GiftCardIssued::class, fn ($n, $c, $to) => $to->routes['mail'] === 'winner@example.com');

        Livewire::test(ManageGiftCards::class)
            ->callAction(TestAction::make('adjust')->table($card), ['amount' => -100, 'note' => 'Correction'])->assertHasNoActionErrors();
        $this->assertEquals(200, $card->fresh()->balance);
        $this->assertSame('Correction', $card->transactions()->first()->note);

        Livewire::test(ManageAffiliatePayouts::class)->callAction('create', ['affiliate_id' => $affiliate->id])->assertHasNoActionErrors();
        $this->assertEquals(100, $affiliate->payouts()->sole()->amount);
    }
}
