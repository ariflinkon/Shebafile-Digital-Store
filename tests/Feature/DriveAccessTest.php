<?php

namespace Tests\Feature;

use App\Models\DriveGrant;
use App\Models\Order;
use App\Models\Product;
use App\Services\Checkout\PaymentService;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DriveAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        app(Settings::class)->setGroup('delivery', ['drive_service_account' => json_encode(['client_email' => 'store@proj.iam.gserviceaccount.com', 'private_key' => $pem])]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/drive/v3/files/*/permissions/*' => Http::response(null, 204),
            'www.googleapis.com/drive/v3/files/*/permissions*' => Http::response(['id' => 'perm-1']),
        ]);
    }

    public function test_buyer_email_gets_drive_access_after_payment_and_loses_it_on_refund(): void
    {
        $product = Product::create(['name' => ['en' => 'AutoCAD pack'], 'status' => 'published', 'regular_price' => 500]);
        $file = $product->files()->create(['name' => 'Course folder', 'external_url' => 'https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOp?usp=sharing', 'drive_private' => true]);
        $this->assertSame('1AbCdEfGhIjKlMnOp', $file->driveId());

        $order = Order::create(['status' => 'pending', 'total' => 500, 'customer_email' => 'Buyer@Gmail.com', 'customer_name' => 'B']);
        $order->items()->create(['product_id' => $product->id, 'name' => 'AutoCAD pack', 'quantity' => 1, 'unit_price' => 500, 'total' => 500]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN1');

        $grant = DriveGrant::sole();
        $this->assertSame(['buyer@gmail.com', 'granted', 'perm-1'], [$grant->email, $grant->status, $grant->permission_id]);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/files/1AbCdEfGhIjKlMnOp/permissions?sendNotificationEmail=false')
            && $r['emailAddress'] === 'buyer@gmail.com' && $r['role'] === 'reader');

        $order->update(['status' => 'refunded']);
        $this->assertSame('revoked', $grant->fresh()->status);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/permissions/perm-1'));
    }

    public function test_switching_a_file_to_private_shares_it_with_existing_buyers(): void
    {
        $product = Product::create(['name' => ['en' => 'Excel kit'], 'status' => 'published', 'regular_price' => 100]);
        $file = $product->files()->create(['name' => 'Files', 'external_url' => 'https://drive.google.com/file/d/1ZyXwVuTsRqPoNm/view']);
        $order = Order::create(['status' => 'pending', 'total' => 100, 'customer_email' => 'old@example.com', 'customer_name' => 'O']);
        $order->items()->create(['product_id' => $product->id, 'name' => 'Excel kit', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN2');
        $this->assertSame(0, DriveGrant::count());

        $file->update(['drive_private' => true]);
        $this->assertSame('granted', DriveGrant::sole()->status);
    }
}
