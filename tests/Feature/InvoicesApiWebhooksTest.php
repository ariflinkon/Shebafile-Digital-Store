<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\InvoiceSettings;
use App\Filament\Resources\ApiTokens\Pages\ManageApiTokens;
use App\Filament\Resources\Webhooks\Pages\CreateWebhook;
use App\Filament\Resources\Webhooks\Pages\EditWebhook;
use App\Filament\Resources\Webhooks\Pages\ListWebhooks;
use App\Jobs\SendWebhook;
use App\Models\ApiToken;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Notifications\NewOrderAlert;
use App\Notifications\OrderDelivery;
use App\Services\Checkout\PaymentService;
use App\Services\Invoices\InvoiceService;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

class InvoicesApiWebhooksTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        View::prependLocation(base_path('tests/Fixtures/views'));
        $this->product = Product::create(['name' => ['en' => 'AutoCAD course', 'bn' => 'অটোক্যাড কোর্স'], 'status' => 'published', 'regular_price' => 1150]);
    }

    protected function paidOrder(array $data = []): Order
    {
        $order = Order::create($data + [
            'number' => (string) random_int(100000, 999999), 'status' => 'pending', 'customer_name' => 'Rina Akter',
            'customer_email' => 'rina@example.com', 'subtotal' => 1150, 'total' => 1150, 'locale' => 'bn',
        ]);
        $order->items()->create(['product_id' => $this->product->id, 'name' => 'AutoCAD course', 'quantity' => 1, 'unit_price' => 1150, 'total' => 1150]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN'.$order->id);

        return $order->fresh();
    }

    protected function admin(): User
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        return $admin;
    }

    public function test_invoice_pdf_with_vat_for_key_holder_and_owner_only(): void
    {
        app(Settings::class)->setGroup('invoice', ['vat_rate' => 15, 'bin' => '001234567-0101', 'prefix' => 'SF-']);
        $customer = $this->makeUser('customer', ['email' => 'rina@example.com']);
        $order = $this->paidOrder(['user_id' => $customer->id]);

        $service = app(InvoiceService::class);
        $this->assertSame('SF-'.$order->number, $service->number($order));
        $this->assertEquals(['rate' => 15.0, 'amount' => 150.0], $service->vat($order)); // 1150 incl. 15% VAT → 150 VAT
        $html = $service->html($order, 'en');
        $this->assertStringContainsString('001234567-0101', $html);
        $this->assertStringContainsString('PAID', $html);

        $this->get(route('order.invoice', $order))->assertNotFound();
        $this->get(route('order.invoice', [$order, 'key' => 'wrong']))->assertNotFound();
        $response = $this->get(route('order.invoice', [$order, 'key' => $order->order_key]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->actingAs($customer)->get(route('order.invoice', [$order, 'download' => 1]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$service->filename($order).'"');
        $this->actingAs($this->makeUser('customer', ['email' => 'other@example.com']))->get(route('order.invoice', $order))->assertNotFound();

        // The order e-mail carries the PDF.
        Notification::assertSentTo(new AnonymousNotifiable, OrderDelivery::class, function (OrderDelivery $n, $channels, $notifiable) {
            return collect($n->toMail($notifiable)->rawAttachments)->contains(fn ($a) => str_starts_with($a['data'], '%PDF'));
        });
    }

    public function test_paid_order_rings_the_admin_bell_and_mails_alert_addresses(): void
    {
        $admin = $this->makeUser('admin');
        $support = $this->makeUser('support');
        $editor = $this->makeUser('content-editor');
        app(Settings::class)->setGroup('general', ['admin_order_alert_emails' => ['owner@shebafile.com']]);

        $this->paidOrder();

        Notification::assertSentTo($admin, NewOrderAlert::class);
        Notification::assertSentTo($support, NewOrderAlert::class); // support role can see orders
        Notification::assertNotSentTo($editor, NewOrderAlert::class);
        Notification::assertSentTo(new AnonymousNotifiable, NewOrderAlert::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'owner@shebafile.com');
    }

    public function test_rest_api_needs_a_valid_key_with_the_right_permission(): void
    {
        $order = $this->paidOrder();
        [$token, $plain] = ApiToken::issue('n8n', ['orders:read', 'coupons:write', 'bogus']);
        $this->assertSame(['orders:read', 'coupons:write'], $token->abilities);

        $this->getJson('/api/v1/orders')->assertUnauthorized();
        $this->withToken('sf_wrong')->getJson('/api/v1/orders')->assertUnauthorized();

        $this->withToken($plain)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.key.name', 'n8n');
        $this->withToken($plain)->getJson('/api/v1/orders?status=processing&per_page=5')->assertOk()
            ->assertJsonPath('meta.total', Order::where('status', 'processing')->count());
        $this->withToken($plain)->getJson('/api/v1/orders/'.$order->number)->assertOk()
            ->assertJsonPath('data.number', $order->number)->assertJsonPath('data.items.0.name', 'AutoCAD course');
        $this->withToken($plain)->getJson('/api/v1/products')->assertForbidden();
        $this->withToken($plain)->patchJson('/api/v1/orders/'.$order->number, ['status' => 'completed'])->assertForbidden();

        $this->withToken($plain)->postJson('/api/v1/coupons', ['code' => 'winback-25', 'type' => 'percent', 'amount' => 25])
            ->assertCreated()->assertJsonPath('data.code', 'winback-25');
        $this->withToken($plain)->postJson('/api/v1/coupons', ['code' => 'x', 'type' => 'percent', 'amount' => 150])->assertUnprocessable();

        [, $writer] = ApiToken::issue('zapier', ['orders:write', 'customers:read', 'reports:read']);
        $this->withToken($writer)->patchJson('/api/v1/orders/'.$order->number, ['status' => 'completed', 'note' => 'Done by Zapier'])
            ->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertTrue($order->notes()->where('note', 'Done by Zapier')->exists());
        $this->withToken($writer)->getJson('/api/v1/reports/sales')->assertOk()->assertJsonPath('data.orders', 1);

        $token->update(['revoked_at' => now()]);
        $this->withToken($plain)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertNotNull($token->fresh()->last_used_at);
    }

    public function test_webhooks_are_signed_retried_and_switched_off_after_many_failures(): void
    {
        Queue::fake();
        $hook = Webhook::create(['name' => 'n8n', 'url' => 'https://n8n.example.com/hook', 'events' => ['order.paid', 'order.created']]);
        Webhook::create(['name' => 'tickets', 'url' => 'https://example.com/t', 'events' => ['ticket.created']]);

        $order = $this->paidOrder();
        $delivery = WebhookDelivery::sole();
        $this->assertSame('order.paid', $delivery->event);
        $this->assertSame($order->number, $delivery->payload['data']['number']);
        Queue::assertPushed(SendWebhook::class, 1);

        $up = true;
        Http::fake(['n8n.example.com/*' => function () use (&$up) {
            return $up ? Http::response(['ok' => true]) : Http::response('down', 500);
        }]);
        (new SendWebhook($delivery->id))->handle();
        $this->assertSame('delivered', $delivery->fresh()->status);
        Http::assertSent(function (HttpRequest $r) use ($hook) {
            preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $r->header('X-ShebaFile-Signature')[0], $m);

            return $r->header('X-ShebaFile-Event')[0] === 'order.paid'
                && hash_equals(hash_hmac('sha256', $m[1].'.'.$r->body(), $hook->fresh()->secret), $m[2]);
        });

        // Failing receiver: the job throws (so the queue retries) and the hook is switched off after MAX_FAILURES.
        $up = false;
        $hook->update(['failures_in_row' => Webhook::MAX_FAILURES - 1]);
        (new SendWebhook($delivery->id))->handle(); // already delivered: not sent again
        $this->assertSame(1, $delivery->fresh()->attempts);
        $failing = $hook->deliveries()->create(['uuid' => 'u-1', 'event' => 'order.paid', 'payload' => ['x' => 1]]);
        $this->assertThrows(fn () => (new SendWebhook($failing->id))->handle());
        $this->assertSame('failed', $failing->fresh()->status);
        $this->assertFalse($hook->fresh()->is_active);
    }

    public function test_admin_screens_for_api_keys_webhooks_and_invoices(): void
    {
        $this->admin();
        Http::fake(['*' => Http::response('ok')]);

        Livewire::test(ManageApiTokens::class)
            ->callAction('create', ['name' => 'n8n', 'abilities' => ['orders:read']])->assertHasNoActionErrors();
        $token = ApiToken::sole();
        $this->assertSame(64, strlen($token->token_hash));
        Livewire::test(ManageApiTokens::class)->callAction(TestAction::make('revoke')->table($token));
        $this->assertNotNull($token->fresh()->revoked_at);

        Livewire::test(CreateWebhook::class)
            ->fillForm(['name' => 'Sheets', 'url' => 'https://script.google.com/x', 'events' => ['order.paid']])
            ->call('create')->assertHasNoFormErrors();
        $hook = Webhook::sole();
        $this->assertStringStartsWith('whsec_', $hook->secret);
        Livewire::test(ListWebhooks::class)->callAction(TestAction::make('test')->table($hook))->assertNotified();
        $this->assertSame('delivered', $hook->deliveries()->sole()->status);
        $this->get(EditWebhook::getUrl(['record' => $hook]))->assertOk();

        Livewire::test(InvoiceSettings::class)->fillForm(['vat_rate' => '7.5', 'bin' => '123'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(7.5, setting('invoice.vat_rate'));
    }
}
