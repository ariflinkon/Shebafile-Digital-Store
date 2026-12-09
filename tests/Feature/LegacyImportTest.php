<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The one-time WooCommerce import, with small made-up CSVs (the real ones hold personal data and stay out of git). */
class LegacyImportTest extends TestCase
{
    protected string $products;

    protected string $orders;

    protected function setUp(): void
    {
        parent::setUp();

        $dir = sys_get_temp_dir().'/sf-import-'.uniqid();
        mkdir($dir);
        $this->products = $dir.'/products.csv';
        $this->orders = $dir.'/orders.csv';

        $this->writeCsv($this->products, [
            ['ID', 'Type', 'SKU', 'Name', 'Published', 'Is featured?', 'Visibility in catalog', 'Short description', 'Description',
                'Date sale price starts', 'Date sale price ends', 'Sold individually?', 'Allow customer reviews?', 'Purchase note',
                'Sale price', 'Regular price', 'Categories', 'Tags', 'Images', 'Download limit', 'Download expiry days', 'Position',
                'Download 1 ID', 'Download 1 name', 'Download 1 URL'],
            ['101', 'simple, downloadable', '', 'অটোক্যাড ফুল কোর্স', '1', '1', 'visible', 'ছোট বিবরণ', '<p>লাইন ১</p>\n<p>লাইন ২</p>',
                '', '', '0', '1', '', '149', '350', 'Education > Courses, Education > Ebooks', 'অটোক্যাড, কোর্স', '', '-1', '-1', '0',
                'abc-1', 'Course link', 'https://old.example/wp-content/uploads/2025/01/course.pdf'],
            ['102', 'simple', '', 'Excel Toolkit', '-1', '0', 'hidden', '', '', '', '', '0', '1', '', '', '99', 'Office', '', '', '', '', '0', '', '', ''],
        ]);

        $this->writeCsv($this->orders, [
            ['order_id', 'status', 'order_date_gmt', 'order_time_gmt', 'date_updated_gmt', 'date_paid_gmt', 'date_completed_gmt', 'wp_user_id',
                'billing_first_name', 'billing_last_name', 'billing_email', 'billing_phone', 'billing_country', 'payment_method',
                'payment_method_title', 'transaction_id', 'currency', 'order_total', 'tax_total', 'discount_total', 'coupon_codes', 'fees',
                'products', 'customer_note', 'created_via', 'ip_address', 'source_type', 'utm_source', 'utm_medium', 'utm_campaign',
                'referrer', 'landing_page', 'device_type'],
            ['5001', 'completed', '2025-06-25', '08:00:00', '2025-06-25 08:10:00', '2025-06-25 08:10:00', '2025-06-25 08:10:00', '0',
                'Karim', 'Ahmed', 'Karim@Example.com ', '01712345678', 'BD', 'bkash', 'bKash', 'TX1', 'BDT', '349.0', '0', '50.0', 'max25', '',
                'অটোক্যাড ফুল কোর্স x1 | Excel Toolkit x1', '', 'checkout', '1.2.3.4', 'utm', 'fb', 'paid', 'c1',
                'https://l.facebook.com/', 'https://old.example/autocad/?fbclid=FB123&x=1', 'Mobile'],
            ['5002', 'cancelled', '2025-06-26', '10:00:00', '2025-06-26 11:00:00', '', '', '0',
                'Karim', '', 'karim@example.com', '+8801712345678', '', 'piprapay', 'ShebaPay', '', 'BDT', '199.0', '0', '0', '', '',
                'Old Removed Product x1', '', 'checkout', '', 'typein', '', '', '', '', '', 'Desktop'],
            ['5003', 'failed', '2025-06-27', '10:00:00', '', '', '', '0', 'Guest', '', '', '', '', '', '', '', 'BDT', '99.0', '0', '0', '', '',
                'Excel Toolkit x1', '', 'checkout', '', '', '', '', '', '', '', ''],
            ['5004', 'auto-draft', '2025-06-28', '10:00:00', '', '', '', '0', '', '', '', '', '', '', '', '', 'BDT', '0', '0', '0', '', '',
                '', '', 'checkout', '', '', '', '', '', '', '', ''],
        ]);
    }

    protected function writeCsv(string $path, array $rows): void
    {
        $h = fopen($path, 'w');
        foreach ($rows as $row) {
            fputcsv($h, $row, escape: '');
        }
        fclose($h);
    }

    protected function import(): void
    {
        $this->artisan('shebafile:import-legacy', ['--products' => $this->products, '--orders' => $this->orders])->assertSuccessful();
    }

    public function test_it_imports_products_customers_and_orders_without_sending_anything(): void
    {
        Mail::fake();
        Notification::fake();

        $this->import();

        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();

        // Products
        $course = Product::where('legacy_id', 101)->firstOrFail();
        $this->assertSame(['bn' => 'অটোক্যাড ফুল কোর্স'], $course->name);
        $this->assertSame('published', $course->status);
        $this->assertSame('course', $course->type);
        $this->assertSame(149.0, $course->price());
        $this->assertNull($course->download_limit);
        $this->assertStringContainsString("</p>\n<p>", $course->description['bn']);
        $this->assertSame(['Courses', 'Ebooks'], $course->categories->map(fn ($c) => t($c->name))->sort()->values()->all());
        $this->assertSame(1, Category::whereNull('parent_id')->where('slug', 'education')->count());
        $this->assertCount(2, $course->tags);
        $this->assertSame('https://old.example/wp-content/uploads/2025/01/course.pdf', $course->files()->first()->external_url);
        $this->assertSame('draft', Product::where('legacy_id', 102)->value('status'));

        // Customers: one account per e-mail, no password, customer role, no marketing consent.
        $this->assertSame(1, User::where('email', 'karim@example.com')->count());
        $karim = User::where('email', 'karim@example.com')->first();
        $this->assertNull($karim->password);
        $this->assertTrue($karim->hasRole('customer'));
        $this->assertSame('+8801712345678', $karim->phone);
        $this->assertSame('import', $karim->source);
        $this->assertFalse((bool) $karim->email_marketing_consent);

        // Orders keep their old number and status; auto-drafts are skipped.
        $this->assertSame(3, Order::count());
        $first = Order::where('number', '5001')->firstOrFail();
        $this->assertSame('completed', $first->status);
        $this->assertSame($karim->id, $first->user_id);
        $this->assertSame('349.00', $first->total);
        $this->assertSame('399.00', $first->subtotal);
        $this->assertSame(['max25'], $first->coupon_codes);
        $this->assertSame('FB123', $first->attribution['fbclid']);
        $this->assertSame('2025-06-25 14:00:00', $first->getRawOriginal('created_at')); // GMT → Asia/Dhaka
        $this->assertCount(2, $first->items);
        $this->assertEqualsWithDelta(399.0, (float) $first->items->sum('total'), 0.01);
        $this->assertSame('cancelled', Order::where('number', '5002')->value('status'));
        $this->assertNull(Order::where('number', '5003')->value('user_id')); // no e-mail → guest order

        // A product no longer in the catalog becomes a hidden draft so the order still links to it.
        $placeholder = Order::where('number', '5002')->first()->items->first()->product;
        $this->assertSame('draft', $placeholder->status);
        $this->assertSame('hidden', $placeholder->visibility);

        $this->assertSame(1, $course->fresh()->sales_count); // only the completed order counts
    }

    public function test_running_it_twice_changes_nothing(): void
    {
        $this->import();
        $counts = fn () => [Product::count(), Category::count(), User::count(), Order::count(),
            \DB::table('order_items')->count(), \DB::table('order_notes')->count()];
        $before = $counts();

        $this->import();

        $this->assertSame($before, $counts());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('shebafile:import-legacy', ['--products' => $this->products, '--orders' => $this->orders, '--dry-run' => true])
            ->assertSuccessful();

        $this->assertSame(0, Product::count());
        $this->assertSame(0, Order::count());
    }
}
