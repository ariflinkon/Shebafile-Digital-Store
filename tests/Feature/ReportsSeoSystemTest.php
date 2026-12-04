<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\SalesReportPage;
use App\Filament\Pages\Settings\SeoSettings;
use App\Filament\Pages\System\SystemTools;
use App\Filament\Resources\NotFoundLogs\Pages\ManageNotFoundLogs;
use App\Filament\Resources\Redirects\Pages\ManageRedirects;
use App\Filament\Widgets\LatestOrders;
use App\Filament\Widgets\RevenueChart;
use App\Filament\Widgets\SalesOverview;
use App\Filament\Widgets\TopProducts;
use App\Models\Category;
use App\Models\NotFoundLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Redirect;
use App\Models\User;
use App\Services\Checkout\PaymentService;
use App\Services\Reports\SalesReport;
use App\Services\System\DatabaseBackup;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

class ReportsSeoSystemTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->product = Product::create(['name' => ['bn' => 'ইনভয়েস অ্যাপ', 'en' => 'Invoice app'], 'slug' => 'invoice-app', 'status' => 'published', 'regular_price' => 1000]);
    }

    protected function admin(string $role = 'admin'): User
    {
        $admin = $this->makeUser($role);
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        return $admin;
    }

    protected function paidOrder(float $total, array $attributes = []): Order
    {
        $order = Order::create($attributes + ['status' => 'pending', 'total' => $total, 'customer_email' => 'k@example.com', 'customer_name' => 'K']);
        $order->items()->create(['product_id' => $this->product->id, 'name' => 'Invoice app', 'quantity' => 1, 'unit_price' => $total, 'total' => $total]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'TXN'.$order->id);

        return $order->fresh();
    }

    public function test_renamed_product_redirects_from_its_old_address_without_chains(): void
    {
        $this->product->update(['slug' => 'invoice-pro']);
        $this->get('/product/invoice-app?ref=fb')->assertRedirect(url('/product/invoice-pro').'?ref=fb')->assertStatus(301);

        $this->product->update(['slug' => 'invoice-max']);
        $this->get('/product/invoice-app')->assertRedirect(url('/product/invoice-max'));
        $this->get('/product/invoice-pro/')->assertRedirect(url('/product/invoice-max'));
        $this->assertSame(3, Redirect::query()->sum('hits'));

        // Renaming back to an old name removes the redirect that would loop.
        $this->product->update(['slug' => 'invoice-app']);
        $this->assertNull(Redirect::query()->where('from_path', '/product/invoice-app')->first());

        $category = Category::create(['name' => ['en' => 'Templates'], 'slug' => 'templates']);
        $category->update(['slug' => 'excel-templates']);
        $this->get('/category/templates')->assertRedirect(url('/category/excel-templates'));
    }

    public function test_missing_pages_are_logged_but_bot_scans_are_not(): void
    {
        $this->get('/old-shop/page', ['referer' => 'https://google.com/'])->assertNotFound();
        $this->get('/Old-Shop/page/')->assertNotFound();
        $this->get('/wp-login.php')->assertNotFound();

        $log = NotFoundLog::sole();
        $this->assertSame('/old-shop/page', $log->path);
        $this->assertSame(2, $log->hits);
        $this->assertSame('https://google.com/', $log->referer);

        $this->admin();
        Livewire::test(ManageNotFoundLogs::class)
            ->callAction(TestAction::make('redirect')->table($log), ['to_url' => '/shop'])
            ->assertHasNoActionErrors();
        $this->assertSame(0, NotFoundLog::count());
        $this->get('/old-shop/page')->assertRedirect(url('/shop'));
    }

    public function test_redirect_csv_import_and_manual_redirect(): void
    {
        $this->admin();
        $csv = tempnam(sys_get_temp_dir(), 'r');
        file_put_contents($csv, "old,new\nhttps://shebafile.com/product/autocad-2024/,/product/autocad,301\n/promo,https://facebook.com/shebafile,302\nbroken\n");
        $this->assertSame(2, ManageRedirects::importCsv($csv));
        $this->get('/promo')->assertRedirect('https://facebook.com/shebafile')->assertStatus(302);
        $this->get('/product/autocad-2024')->assertStatus(301);

        Livewire::test(ManageRedirects::class)
            ->callAction('create', ['from_path' => '/PROMO/', 'to_url' => '/x', 'status_code' => 301, 'is_active' => true])
            ->assertHasActionErrors(['from_path']);
    }

    public function test_sitemap_and_robots(): void
    {
        Product::create(['name' => ['en' => 'Hidden'], 'slug' => 'hidden', 'status' => 'published', 'regular_price' => 10, 'seo' => ['noindex' => true]]);
        Product::create(['name' => ['en' => 'Draft'], 'slug' => 'draft-one', 'status' => 'draft', 'regular_price' => 10]);

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<loc>'.url('/product/invoice-app').'</loc>', $xml);
        $this->assertStringContainsString('hreflang="en" href="'.url('/product/invoice-app').'?lang=en"', $xml);
        $this->assertStringNotContainsString('hidden', $xml);
        $this->assertStringNotContainsString('draft-one', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /checkout')->assertSee('Sitemap: '.route('sitemap'))
            ->assertDontSee(config('shebafile.admin_path').'/');
        app(Settings::class)->setGroup('seo', ['noindex_site' => true, 'google_verification' => 'gv-123']);
        $this->get('/robots.txt')->assertSee("Disallow: /\n", false);
        $this->get('/')->assertSee('<meta name="robots" content="noindex, nofollow">', false)->assertSee('gv-123');
    }

    public function test_sales_report_numbers(): void
    {
        $this->paidOrder(1000, ['attribution' => ['utm_source' => 'facebook']])->update(['payment_method_title' => 'bKash']);
        $this->paidOrder(500, ['attribution' => ['gclid' => 'abc']]);
        $this->paidOrder(300);
        Order::create(['status' => 'pending', 'total' => 999, 'customer_email' => 'x@example.com']);

        $report = SalesReport::between(today()->subDays(6), today());
        $summary = $report->summary();
        $this->assertSame(1800.0, $summary['revenue']);
        $this->assertSame(3, $summary['orders']);
        $this->assertSame(600.0, $summary['average']);
        $this->assertSame(3, $summary['items']);
        $this->assertCount(7, $report->daily());
        $this->assertSame(['revenue' => 1800.0, 'orders' => 3], $report->daily()[today()->toDateString()]);
        $this->assertSame([['product_id' => $this->product->id, 'name' => 'Invoice app', 'quantity' => 3, 'revenue' => 1800.0]], $report->products());
        $this->assertSame(['facebook', 'google', 'direct'], array_column($report->sources(), 'source'));
        $this->assertSame('bKash', $report->paymentMethods()[0]['method']);
        $this->assertSame(50.0, SalesReport::change(150, 100));
    }

    public function test_dashboard_reports_and_system_screens(): void
    {
        $this->paidOrder(1000);
        $this->admin();

        $this->get('/admin')->assertOk();
        Livewire::test(SalesOverview::class)->assertSee('Revenue today')->assertSee('1,000');
        Livewire::test(RevenueChart::class)->assertOk();
        Livewire::test(LatestOrders::class)->assertSee('k@example.com');
        Livewire::test(TopProducts::class)->assertSee('Invoice app');
        $this->get('/admin/reports/sales')->assertOk()->assertSee('Best sellers');
        $this->get('/admin/system')->assertOk()->assertSee('Never ran');
        $this->get('/admin/settings/seo')->assertOk();
        $this->get('/admin/redirects')->assertOk();
        $this->get('/admin/not-found-logs')->assertOk();

        Livewire::test(SalesReportPage::class)->call('preset', 'month')->assertSet('from', today()->startOfMonth()->toDateString())
            ->callAction('export')->assertHasNoActionErrors()->assertFileDownloaded();

        Livewire::test(SeoSettings::class)->set('data.google_verification', 'abc')->call('save')->assertHasNoErrors();
        $this->assertSame('abc', setting('seo.google_verification'));
    }

    public function test_support_staff_do_not_see_revenue(): void
    {
        $this->admin('support');
        $this->get('/admin')->assertOk();
        $this->assertFalse(SalesOverview::canView());
        $this->assertTrue(LatestOrders::canView());
        $this->get('/admin/reports/sales')->assertForbidden();
        $this->get('/admin/system')->assertForbidden();
    }

    public function test_database_backup_can_be_restored(): void
    {
        $this->paidOrder(1000);
        Storage::fake('local');
        $this->admin();

        Livewire::test(SystemTools::class)->callAction('backup')->assertHasNoActionErrors();
        $backup = app(DatabaseBackup::class)->list()[0];

        $pdo = new PDO('sqlite::memory:');
        $pdo->exec(gzdecode(Storage::disk('local')->get($backup['path'])));
        $this->assertSame(1, (int) $pdo->query('select count(*) from orders')->fetchColumn());
        $this->assertSame('Invoice app', $pdo->query('select name from order_items')->fetchColumn());
        $this->assertSame(User::count(), (int) $pdo->query('select count(*) from users')->fetchColumn());

        Livewire::test(SystemTools::class)->call('downloadBackup', $backup['name'])->assertFileDownloaded($backup['name']);
        Livewire::test(SystemTools::class)->call('downloadBackup', '../../.env')->assertNoFileDownloaded();

        $this->assertSame(0, app(DatabaseBackup::class)->prune(7));
        $this->artisan('shebafile:backup --keep=1')->assertSuccessful();
        $this->assertCount(1, app(DatabaseBackup::class)->list());
    }
}
