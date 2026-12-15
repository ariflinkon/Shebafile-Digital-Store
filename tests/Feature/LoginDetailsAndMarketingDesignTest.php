<?php

namespace Tests\Feature;

use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Filament\Resources\MessageTemplates\Pages\ManageMessageTemplates;
use App\Marketing\MarketingEmailHtml;
use App\Models\MessageTemplate;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductFile;
use App\Models\User;
use App\Notifications\OrderDelivery;
use App\Services\Auth\OrderCredentials;
use App\Services\Mail\BrandedMail;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Every order e-mail carries sign-in details; marketing e-mails use the branded layouts and custom HTML. */
class LoginDetailsAndMarketingDesignTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->setGroup('payments', ['test_gateway' => true]);
        $this->product = Product::create(['name' => ['bn' => 'ফ্রি কিট', 'en' => 'Free Kit'], 'status' => 'published', 'regular_price' => 0]);
        ProductFile::create(['product_id' => $this->product->id, 'name' => 'Kit', 'external_url' => 'https://drive.google.com/drive/folders/free1']);
        Notification::fake();
    }

    protected function freeOrder(string $email, string $token): Order
    {
        $this->post(route('cart.add', $this->product->id));
        $this->post(route('checkout.store'), [
            'name' => 'Karim Ahmed', 'email' => $email, 'phone' => '01712345678', 'checkout_token' => str_repeat($token, 40),
        ])->assertRedirect();

        return Order::query()->latest('id')->firstOrFail();
    }

    protected function deliveryHtml(Order $order): string
    {
        $html = null;
        Notification::assertSentOnDemand(OrderDelivery::class, function (OrderDelivery $n, array $channels, AnonymousNotifiable $to) use ($order, &$html) {
            if ($n->order->id !== $order->id) {
                return false;
            }
            $html = BrandedMail::render($n->toMail($to));

            return true;
        });

        return (string) $html;
    }

    public function test_free_order_e_mail_has_login_details_also_for_a_repeat_order(): void
    {
        $first = $this->freeOrder('karim@example.com', 'a');
        $this->assertTrue($first->isPaid());
        $password = app(OrderCredentials::class)->defaultPassword($first);
        $this->assertNotNull($password);
        $this->assertStringContainsString($password, $this->deliveryHtml($first));

        // Bought again with the same address before choosing a password: the same login details.
        $second = $this->freeOrder('karim@example.com', 'b');
        $html = $this->deliveryHtml($second);
        $this->assertStringContainsString('karim@example.com', $html);
        $this->assertStringContainsString($password, $html);
        // The thank-you page of the second order (anyone can type an address) does not reveal it.
        $this->assertFalse(app(OrderCredentials::class)->canSetPassword($second, false));
    }

    public function test_existing_account_without_password_gets_one_by_e_mail_only(): void
    {
        $user = $this->makeUser('customer', ['email' => 'old@example.com', 'password' => null, 'status' => User::STATUS_ACTIVE]);
        $order = $this->freeOrder('old@example.com', 'c');

        $password = app(OrderCredentials::class)->defaultPassword($order);
        $this->assertNotNull($password);
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
        $this->assertTrue($user->fresh()->must_set_password);
        $this->assertStringContainsString($password, $this->deliveryHtml($order));

        $this->assertFalse(app(OrderCredentials::class)->canSetPassword($order, false));
        $this->get(route('order.received', ['order' => $order->number, 'key' => $order->order_key]))
            ->assertOk()->assertDontSee($password);
    }

    public function test_account_with_own_password_gets_username_and_one_click_change(): void
    {
        $user = $this->makeUser('customer', ['email' => 'own@example.com', 'password' => 'MyOwnPass123', 'status' => User::STATUS_ACTIVE]);
        $order = $this->freeOrder('own@example.com', 'd');
        $this->assertTrue(Hash::check('MyOwnPass123', $user->fresh()->password)); // untouched

        $html = $this->deliveryHtml($order);
        $this->assertStringContainsString('own@example.com', $html);
        $this->assertStringContainsString(e(__('mail.login.own_password')), $html);
        $this->assertStringContainsString('set-password', $html);

        // The e-mailed link changes the password in one step.
        $url = app(OrderCredentials::class)->setPasswordUrl($order, viaMail: true);
        $this->post($url, ['password' => 'NewPass12345', 'password_confirmation' => 'NewPass12345'])->assertRedirect(route('account.downloads'));
        $this->assertTrue(Hash::check('NewPass12345', $user->fresh()->password));
    }

    public function test_marketing_e_mail_uses_branded_layout_buttons_and_custom_html(): void
    {
        $text = MessageTemplate::create(['name' => 'Cart', 'channel' => 'email', 'style' => 'spotlight', 'align' => 'center',
            'subject' => ['bn' => 'কার্ট'], 'body' => ['bn' => "হ্যালো {first_name},\n\n{cart_url}"]]);
        $this->assertStringContainsString('href="{cart_url}"', $text->compiled['bn']);
        $vars = MessageTemplateResource::sampleVariables();
        $html = MarketingEmailHtml::render($text, $vars, 'কার্ট', null, 'bn');
        $this->assertStringContainsString(e(__('marketing.email_link.cart_url', [], 'bn')), $html);
        $this->assertStringContainsString('shebafile-logo-email', $html);

        $custom = MessageTemplate::create(['name' => 'Thanks', 'channel' => 'email', 'html_mode' => true, 'subject' => ['en' => 'Thanks'],
            'html' => ['en' => '<style>.x{color:#13804A}</style><h1 class="sf-h1 x">Hi {first_name}</h1><script>alert(1)</script>{login_box}']]);
        $this->assertStringNotContainsString('<script', $custom->compiled['en']);
        $this->assertNotEmpty($custom->body['en']); // text copy made from the HTML
        $html = MarketingEmailHtml::render($custom, $vars, 'Thanks', null, 'en');
        $this->assertStringContainsString('Hi Rahim', $html);
        $this->assertStringContainsString('Sheba123456', $html);
        $this->assertStringContainsString('#13804A', $html);
    }

    public function test_admin_creates_custom_html_message_template_with_preview(): void
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        Livewire::test(ManageMessageTemplates::class)
            ->callAction('create', ['name' => 'Eid', 'channel' => 'email', 'style' => 'colored', 'html_mode' => true,
                'subject' => ['bn' => 'ঈদ অফার'], 'html' => ['bn' => '<p>ঈদ মোবারক {first_name}!</p><a class="sf-btn" href="{site_url}">শপ</a>']])
            ->assertHasNoActionErrors();
        $template = MessageTemplate::query()->where('name', 'Eid')->sole();
        $this->assertTrue($template->html_mode);
        $this->assertStringContainsString('background:#771095', $template->compiled['bn']);

        $get = fn ($key) => data_get(['style' => 'colored', 'html_mode' => true, 'subject' => ['bn' => 'ঈদ'], 'html' => ['bn' => '<p>ঈদ মোবারক</p>']], $key);
        $this->assertStringContainsString('ঈদ মোবারক', html_entity_decode((string) MessageTemplateResource::preview($get, 'bn')));
    }
}
