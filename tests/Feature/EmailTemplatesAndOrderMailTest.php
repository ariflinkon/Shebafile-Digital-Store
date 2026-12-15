<?php

namespace Tests\Feature;

use App\Filament\Resources\EmailTemplates\EmailTemplateResource;
use App\Filament\Resources\EmailTemplates\Pages\ManageEmailTemplates;
use App\Filament\Resources\MessageTemplates\Pages\ManageMessageTemplates;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\EmailTemplate;
use App\Models\MediaItem;
use App\Models\MessageTemplate;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductFile;
use App\Notifications\NewOrderAlert;
use App\Notifications\OrderCancelled;
use App\Notifications\OrderDelivery;
use App\Notifications\OrderFailed;
use App\Services\Auth\OrderCredentials;
use App\Services\Checkout\PaymentService;
use App\Services\Mail\BrandedMail;
use App\Services\Mail\EmailHtml;
use App\Services\Mail\EmailTemplates;
use App\Services\Mail\EmailTemplateTransfer;
use App\Services\Media\MediaLibrary;
use App\Support\RecentOrders;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Custom HTML e-mail templates, branded order e-mails, inline password on the thank-you page, recent orders, admin tabs, media picker. */
class EmailTemplatesAndOrderMailTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->setGroup('payments', ['test_gateway' => true]);
        $this->product = Product::create(['name' => ['bn' => 'এক্সেল কিট', 'en' => 'Excel Kit'], 'status' => 'published', 'regular_price' => 500]);
        ProductFile::create(['product_id' => $this->product->id, 'name' => 'Excel Kit files', 'external_url' => 'https://drive.google.com/drive/folders/abc123XYZ']);
    }

    protected function guestCheckout(): Order
    {
        Notification::fake();
        $this->post(route('cart.add', $this->product->id));
        $this->post(route('checkout.store'), [
            'name' => 'Karim Ahmed', 'email' => 'karim@example.com', 'phone' => '01712345678', 'checkout_token' => str_repeat('c', 40),
        ])->assertRedirect();

        return Order::query()->latest('id')->firstOrFail();
    }

    /** Sends the notification through the real mail channel and returns the HTML that went out. */
    protected function sentHtml(callable $send): string
    {
        $html = null;
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$html) {
            $html = $event->message->getHtmlBody();
        });
        Notification::swap(new ChannelManager(app())); // the real channel, not the fake
        $send();

        return (string) $html;
    }

    public function test_compiler_inlines_classes_removes_script_and_keeps_placeholders(): void
    {
        $out = EmailHtml::compile('<style>.x{color:red}</style><h1 class="sf-h1">স্বাগতম {customer_name}</h1>'
            .'<a class="sf-btn" href="{downloads_url}" onclick="steal()">ডাউনলোড</a><script>alert(1)</script>'
            .'<iframe src="https://evil.test"></iframe><a href="javascript:alert(1)">x</a><p class="x">Hi</p>');

        $this->assertStringContainsString('স্বাগতম {customer_name}', $out); // Bangla stays UTF-8, placeholder untouched
        $this->assertStringContainsString('href="{downloads_url}"', $out);
        $this->assertStringContainsString('background:#771095', $out);
        $this->assertStringContainsString('color:red', $out);
        foreach (['<script', '<iframe', 'onclick', 'javascript:', 'class=', '<style'] as $bad) {
            $this->assertStringNotContainsString($bad, $out);
        }

        $filled = EmailHtml::fill($out, ['customer_name' => '<b>Rahim</b>', 'downloads_url' => 'https://x.test/?a=1&b=2'], ['product_list' => '<table></table>']);
        $this->assertStringContainsString('&lt;b&gt;Rahim&lt;/b&gt;', $filled);
        $this->assertStringContainsString('href="https://x.test/?a=1&amp;b=2"', $filled);
    }

    public function test_pre_inlined_json_import_is_fast_path_and_clears_the_cache(): void
    {
        EmailTemplate::active('order_failed'); // warm the cache
        $json = app(EmailTemplateTransfer::class)->sample();
        $this->assertStringNotContainsString('class=', $json); // sample is already inlined

        $result = app(EmailTemplateTransfer::class)->importJson($json);
        $this->assertSame(4, $result['created']);
        $this->assertSame([], $result['skipped']);

        $failed = EmailTemplate::query()->where('key', 'order_failed')->sole();
        $this->assertTrue($failed->html_mode);
        $this->assertGreaterThan(0, $failed->size);
        $this->assertLessThan(40 * 1024, $failed->size);
        $this->assertNotNull(EmailTemplate::active('order_failed')); // cache was cleared by the import

        // Unknown keys are reported, a single object works, and export round-trips.
        $result = app(EmailTemplateTransfer::class)->importJson('{"key":"nope","html":"<p>x</p>"}');
        $this->assertSame(['nope'], $result['skipped']);
        $again = app(EmailTemplateTransfer::class)->importJson(app(EmailTemplateTransfer::class)->export());
        $this->assertSame(4, $again['updated']);
    }

    public function test_delivery_email_has_drive_buttons_and_login_details_in_the_branded_layout(): void
    {
        $order = $this->guestCheckout();
        $password = app(OrderCredentials::class)->defaultPassword($order);
        app(PaymentService::class)->markPaid($order->fresh(), 'test', 'Test');

        Notification::assertSentOnDemand(OrderDelivery::class, function (OrderDelivery $n, array $channels, AnonymousNotifiable $to) use ($password) {
            $html = BrandedMail::render($n->toMail($to));

            return str_contains($html, 'https://drive.google.com/drive/folders/abc123XYZ')
                && str_contains($html, $password)
                && str_contains($html, 'karim@example.com')
                && str_contains($html, route('login'))
                && str_contains($html, 'shebafile-logo-email.png')
                && strlen($html) < 40 * 1024;
        });
    }

    public function test_custom_html_template_is_used_when_sending(): void
    {
        EmailTemplate::create(['key' => 'order_delivery', 'html_mode' => true,
            'subject' => ['bn' => 'অর্ডার {order_number}', 'en' => 'Order {order_number} ready'],
            'html' => ['en' => '<h1 class="sf-h1">Hi {customer_name}</h1>{drive_links}{credentials_box}<p>{site_name}</p>']]);
        $order = $this->guestCheckout();
        $order->update(['locale' => 'en']);
        app(PaymentService::class)->markPaid($order->fresh(), 'test', 'Test');
        $password = app(OrderCredentials::class)->defaultPassword($order->fresh());

        $html = $this->sentHtml(fn () => Notification::route('mail', 'karim@example.com')
            ->notifyNow((new OrderDelivery($order->fresh()))->locale('en')));

        $this->assertStringContainsString('Hi Karim Ahmed', $html);
        $this->assertStringContainsString('font-size:22px', $html);
        $this->assertStringContainsString('abc123XYZ', $html);
        $this->assertStringContainsString($password, $html);
        $this->assertStringNotContainsString('{', strip_tags($html));
    }

    public function test_cancelled_and_failed_orders_email_the_customer(): void
    {
        $order = $this->guestCheckout();
        $order->update(['status' => 'failed']);
        Notification::assertSentOnDemand(OrderFailed::class, function (OrderFailed $n, array $channels, AnonymousNotifiable $to) use ($order) {
            $html = BrandedMail::render($n->toMail($to));

            return str_contains($html, e(route('order.received', ['order' => $order->number, 'key' => $order->order_key])))
                && str_contains($html, e(__('mail.failed.action')));
        });

        $order->update(['status' => 'cancelled']);
        Notification::assertSentOnDemandTimes(OrderCancelled::class, 1);

        // Switched off in Settings → General → Orders.
        app(Settings::class)->set('general.order_status_emails', false);
        $second = $this->guestCheckout();
        $second->update(['status' => 'cancelled']);
        Notification::assertSentOnDemandTimes(OrderCancelled::class, 0);
    }

    public function test_layout_styles_store_default_and_per_template_override(): void
    {
        $order = $this->guestCheckout();
        $marks = ['classic' => 'border-top:3px solid #771095', 'banner' => 'shebafile-logo-email-white.png', 'minimal' => 'max-width:560px', 'receipt' => '2px dashed #E4DCEF', 'colored' => 'background:#771095', 'midnight' => 'background:#1B1356', 'lavender' => 'max-width:600px;background:#F6F3FB', 'framed' => 'border:2px solid #1B1356', 'stripe' => 'width:6px;background:#771095',
            'spotlight' => 'height:3px;line-height:3px', 'headline' => 'font-size:24px;line-height:32px', 'edge' => 'padding:26px 16px 20px;border-bottom:4px solid #771095'];
        foreach ($marks as $style => $mark) {
            app(Settings::class)->set('mail.template_style', $style);
            $html = BrandedMail::render((new OrderCancelled($order))->toMail(new AnonymousNotifiable));
            $this->assertStringContainsString($mark, $html, $style);
        }

        // A template's own style wins over the store default.
        app(Settings::class)->set('mail.template_style', 'classic');
        EmailTemplate::create(['key' => 'order_cancelled', 'style' => 'receipt', 'subject' => ['bn' => 'বাতিল', 'en' => 'Cancelled']]);
        $html = $this->sentHtml(fn () => Notification::route('mail', 'karim@example.com')->notifyNow(new OrderCancelled($order)));
        $this->assertStringContainsString('2px dashed #E4DCEF', $html);
        $this->assertSame('classic', BrandedMail::style('nope'));

        // Centred: the body and the button tables are centred.
        app(Settings::class)->set('mail.template_align', 'center');
        $html = BrandedMail::render((new OrderFailed($order))->toMail(new AnonymousNotifiable));
        $this->assertStringContainsString('text-align:center', $html);
        $this->assertStringContainsString('<table role="presentation" align="center"', $html);
        $this->assertStringContainsString('auto', $html);
        $this->assertStringNotContainsString('data-sfbtn', $html);

        // Dark version swaps the palette and uses the white logo; the menu row shows when switched on.
        app(Settings::class)->set('mail.template_theme', 'dark');
        app(Settings::class)->set('mail.template_menu', true);
        $html = BrandedMail::render((new OrderFailed($order))->toMail(new AnonymousNotifiable));
        $this->assertStringContainsString('background:#17114A', $html);
        $this->assertStringContainsString('shebafile-logo-email-white.png', $html);
        $this->assertStringNotContainsString('color:#1B1356', $html);
        $this->assertStringContainsString(route('shop'), $html);
    }

    public function test_admin_alert_uses_the_branded_layout(): void
    {
        $order = $this->guestCheckout();
        $html = BrandedMail::render((new NewOrderAlert($order, ['mail']))->toMail(new AnonymousNotifiable));
        $this->assertStringContainsString($order->number, $html);
        $this->assertStringContainsString('karim@example.com', $html);
        $this->assertStringContainsString('border-top:3px solid #771095', $html);
    }

    public function test_thank_you_page_sets_the_password_inline(): void
    {
        $order = $this->guestCheckout();
        app(PaymentService::class)->markPaid($order->fresh(), 'test', 'Test');
        $order->refresh();
        $password = app(OrderCredentials::class)->defaultPassword($order);

        $page = $this->get(route('order.received', ['order' => $order->number, 'key' => $order->order_key]))->assertOk()
            ->assertSee('class="setpw-in"', false)->assertSee('name="password_confirmation"', false)->assertSee($password);
        preg_match('/<form method="post" action="([^"]+)" class="setpw-in"/', $page->getContent(), $m);
        $action = html_entity_decode($m[1]);
        $this->assertStringContainsString('signature=', $action);

        $this->post($action, ['password' => 'MyOwn2026', 'password_confirmation' => 'MyOwn2026'])->assertRedirect(route('account.downloads'));
        $user = $order->user->fresh();
        $this->assertTrue(Hash::check('MyOwn2026', $user->password));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNull(app(OrderCredentials::class)->defaultPassword($order->fresh())); // default password cleared
    }

    public function test_product_page_shows_recent_orders(): void
    {
        $this->guestCheckout();
        Cache::forget('storefront.recent_orders');
        $this->assertNotEmpty(RecentOrders::latest());

        $this->get(route('product.show', $this->product->slug))->assertOk()
            ->assertSee('class="recent"', false)->assertSee('Karim Ahmed')->assertSee('ka***@example.com');
    }

    public function test_admin_screens_message_tabs_email_import_and_media_picker(): void
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        $email = MessageTemplate::create(['name' => 'Mail one', 'channel' => 'email', 'subject' => ['en' => 'Hi'], 'body' => ['en' => 'Hello']]);
        $sms = MessageTemplate::create(['name' => 'SMS one', 'channel' => 'sms', 'body' => ['en' => 'Hello']]);
        Livewire::test(ManageMessageTemplates::class)->assertCanSeeTableRecords([$email, $sms])
            ->set('activeTab', 'sms')->assertCanSeeTableRecords([$sms])->assertCanNotSeeTableRecords([$email]);

        Livewire::test(ManageEmailTemplates::class)
            ->callAction('import', ['format' => 'json', 'paste' => app(EmailTemplateTransfer::class)->sample()])
            ->assertHasNoActionErrors();
        $this->assertSame(4, EmailTemplate::count());

        // Editor with live preview: classes are inlined on save and the size is stored.
        Livewire::test(ManageEmailTemplates::class)
            ->callAction('create', ['key' => 'ticket_received', 'html_mode' => true, 'is_active' => true,
                'subject' => ['bn' => 'টিকিট', 'en' => 'Ticket'], 'html' => ['bn' => '<p class="sf-h1">হ্যালো {customer_name}</p><script>x()</script>']])
            ->assertHasNoActionErrors();
        $ticket = EmailTemplate::query()->where('key', 'ticket_received')->sole();
        $this->assertStringContainsString('font-size:22px', $ticket->compiled['bn']);
        $this->assertStringNotContainsString('<script', $ticket->compiled['bn']);
        $this->assertGreaterThan(0, $ticket->size);
        Livewire::test(ManageEmailTemplates::class)->callAction('addAll');
        $this->assertSame(count(EmailTemplates::KEYS), EmailTemplate::count());
        $this->assertStringContainsString('iframe', (string) EmailTemplateResource::preview(
            fn ($path) => ['html_mode' => true, 'html.bn' => '<p>{customer_name}</p>'][$path] ?? null, 'bn'));
        $this->assertNotEmpty(EmailTemplates::placeholders('order_delivery'));

        // Media library picker on the product form, and uploads join the library.
        Storage::fake('uploads');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        Storage::disk('uploads')->put('media/2026/12/cover.png', $png);
        Storage::disk('uploads')->put('products/upload.png', $png);
        app(MediaLibrary::class)->register('media/2026/12/cover.png');

        Livewire::test(EditProduct::class, ['record' => $this->product->getRouteKey()])
            ->callAction(TestAction::make('mediaLibrary_thumbnail')->schemaComponent('thumbnail'), ['paths' => 'media/2026/12/cover.png'])
            ->callAction(TestAction::make('mediaLibrary_gallery')->schemaComponent('gallery'), ['paths' => ['media/2026/12/cover.png']])
            ->call('save')->assertHasNoFormErrors();
        $product = $this->product->fresh();
        $this->assertSame('media/2026/12/cover.png', $product->thumbnail);
        $this->assertSame(['media/2026/12/cover.png'], array_values((array) $product->gallery));

        $product->update(['sample_file' => 'products/upload.png']);
        $this->assertTrue(MediaItem::query()->where('path', 'products/upload.png')->exists());
    }
}
