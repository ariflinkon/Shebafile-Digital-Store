<?php

namespace Tests\Feature;

use App\Filament\Actions\ExportCsvAction;
use App\Filament\Pages\Reports\AnalyticsPage;
use App\Filament\Resources\Menus\MenuResource;
use App\Filament\Resources\Menus\Pages\CreateMenu;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Widgets\NeedsAttention;
use App\Http\Controllers\ToolController;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductDailyStat;
use App\Models\Review;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Catalog\ProductCsv;
use App\Services\Reports\StoreAnalytics;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAuditTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->admin = $this->makeUser('admin');
        $this->admin->toggleEmailAuthentication(true);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel('admin');
    }

    public function test_menus_are_built_in_the_admin_and_resolved_for_the_storefront(): void
    {
        $page = Page::create(['title' => ['bn' => 'আমাদের সম্পর্কে', 'en' => 'About us'], 'slug' => 'about', 'status' => 'published']);
        $category = Category::create(['name' => ['bn' => 'কোর্স', 'en' => 'Courses']]);
        $product = Product::create(['name' => ['en' => 'AutoCAD kit'], 'status' => 'published', 'regular_price' => 100]);
        Page::create(['title' => ['en' => 'Refund policy'], 'slug' => 'refund', 'status' => 'published', 'placement' => 'legal']);

        $this->get('/admin/menus')->assertOk();
        $this->get('/admin/menus/create')->assertOk();

        Livewire::test(CreateMenu::class)
            ->fillForm([
                'location' => 'footer_1',
                'title' => ['bn' => 'কোম্পানি', 'en' => 'Company'],
                'is_active' => true,
                'items' => [
                    ['type' => 'page', 'target' => $page->id, 'label' => ['bn' => '', 'en' => ''], 'children' => []],
                    ['type' => 'category', 'target' => $category->id, 'label' => ['bn' => '', 'en' => ''], 'badge' => ['bn' => 'নতুন', 'en' => 'New'],
                        'children' => [['type' => 'product', 'target' => $product->id, 'label' => ['bn' => '', 'en' => '']]]],
                    ['type' => 'url', 'url' => 'https://facebook.com/shebafile', 'label' => ['bn' => 'ফেসবুক', 'en' => 'Facebook'], 'new_tab' => true, 'children' => []],
                    ['type' => 'url', 'url' => 'javascript:alert(1)', 'label' => ['en' => 'Bad']],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors();

        $menu = Menu::create(['location' => 'footer_1', 'title' => ['bn' => 'কোম্পানি', 'en' => 'Company'], 'is_active' => true, 'items' => [
            ['type' => 'page', 'target' => $page->id, 'label' => ['bn' => '', 'en' => ''], 'children' => []],
            ['type' => 'category', 'target' => $category->id, 'badge' => ['bn' => 'নতুন', 'en' => 'New'],
                'children' => [['type' => 'product', 'target' => $product->id]]],
            ['type' => 'url', 'url' => 'https://facebook.com/shebafile', 'label' => ['bn' => 'ফেসবুক', 'en' => 'Facebook'], 'new_tab' => true],
            ['type' => 'route', 'target' => 'blog.index'],
        ]]);

        $en = Menu::for('footer_1', 'en');
        $this->assertSame('Company', $en['title']);
        $this->assertSame(['About us', 'Courses', 'Facebook', 'Blog'], array_column($en['items'], 'label'));
        $this->assertSame($page->url('en'), $en['items'][0]['url']);
        $this->assertSame('New', $en['items'][1]['badge']);
        $this->assertSame('AutoCAD kit', $en['items'][1]['children'][0]['label']);
        $this->assertTrue($en['items'][2]['new_tab']);
        $this->assertSame('কোম্পানি', Menu::for('footer_1', 'bn')['title']);

        // Pages placed in the footer from the page itself are appended.
        $this->assertSame(['Refund policy', 'Refund policy', 'Privacy policy', 'Terms and conditions'], array_column(Menu::for('footer_bottom', 'en')['items'], 'label'));

        // Unpublishing a linked record removes its link (cache flushed by the record's save).
        $page->update(['status' => 'draft']);
        $product->delete();
        $items = Menu::for('footer_1', 'en')['items'];
        $this->assertSame(['Courses', 'Facebook', 'Blog'], array_column($items, 'label'));
        $this->assertSame([], $items[1]['children']);

        // A switched-off menu is empty; unknown locations never throw.
        $menu->update(['is_active' => false]);
        $this->assertSame([], menu('footer_1')['items']);
        $this->assertSame([], menu('nowhere')['items']);

        $this->get('/admin/menus/'.$menu->id.'/edit')->assertOk();
    }

    public function test_valid_menu_saves_from_the_admin_form(): void
    {
        $page = Page::create(['title' => ['en' => 'Contact'], 'slug' => 'contact', 'status' => 'published']);

        Livewire::test(CreateMenu::class)
            ->fillForm([
                'location' => 'header',
                'is_active' => true,
                'items' => [['type' => 'page', 'target' => $page->id], ['type' => 'url', 'url' => '/help', 'label' => ['en' => 'Help']]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['Contact', 'Help'], array_column(Menu::for('header', 'en')['items'], 'label'));
    }

    public function test_new_records_return_to_the_list_after_create(): void
    {
        Livewire::test(CreateMenu::class)
            ->fillForm(['location' => 'footer_2', 'is_active' => true, 'items' => [['type' => 'url', 'url' => '/help', 'label' => ['en' => 'Help']]]])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(MenuResource::getUrl('index'));
    }

    public function test_main_menu_is_editable_and_drives_the_header_mega_menus(): void
    {
        $category = Category::create(['name' => ['en' => 'Video courses', 'bn' => 'ভিডিও কোর্স']]);
        $main = Menu::query()->where('location', 'main')->firstOrFail(); // made by the migration
        $this->assertSame(['categories', 'links', 'software', 'deals', 'links', 'help', 'links'], array_column($main->items, 'display'));

        // Rename "Courses" and give it a mega menu column with its own links.
        $items = $main->items;
        $items[1]['label'] = ['bn' => 'কোর্সসমূহ', 'en' => 'All courses'];
        $items[1]['children'] = [['type' => 'category', 'target' => $category->id, 'children' => [
            ['type' => 'url', 'url' => '/learn-excel', 'label' => ['en' => 'Excel', 'bn' => 'এক্সেল']],
        ]]];
        $main->update(['items' => $items]);

        $resolved = Menu::for('main', 'en')['items'];
        $this->assertSame('All courses', $resolved[1]['label']);
        $this->assertSame('Video courses', $resolved[1]['children'][0]['label']);
        $this->assertSame('Excel', $resolved[1]['children'][0]['children'][0]['label']);
        $this->assertContains('Free tools', array_column($resolved, 'label'));

        $this->get('/?lang=en')->assertOk()->assertSee('All courses')->assertSee('Excel')->assertSee('class="megain m-cols"', false)
            ->assertSee(route('tools.index'), false);
        $this->get('/admin/menus/'.$main->id.'/edit')->assertOk();
    }

    public function test_free_tools_pages_and_account_menu(): void
    {
        $this->get('/free-tools')->assertOk()->assertSee(route('tools.show', 'income-tax'), false);
        foreach (ToolController::TOOLS as $tool) {
            $this->get('/free-tools/'.$tool)->assertOk()->assertSee('data-tool="'.$tool.'"', false);
        }
        $this->get('/free-tools/unknown')->assertNotFound();

        // Guests see log in + create account inside "My account", with language there too.
        $this->get('/')->assertOk()->assertSee('class="ddm accm"', false)->assertSee(route('register'), false)->assertSee(route('preferences.locale', 'en'), false);
    }

    protected function paid(Product $product, float $total, string $email, ?string $paidAt = null, array $attributes = []): Order
    {
        $order = Order::create($attributes + ['status' => 'completed', 'total' => $total, 'customer_email' => $email, 'customer_name' => 'Buyer',
            'paid_at' => $paidAt ?? now(), 'device_type' => 'mobile']);
        $order->items()->create(['product_id' => $product->id, 'name' => t($product->name), 'quantity' => 1, 'unit_price' => $total, 'total' => $total]);

        return $order;
    }

    public function test_product_views_and_carts_are_counted_after_the_response(): void
    {
        $product = Product::create(['name' => ['en' => 'Kit'], 'status' => 'published', 'regular_price' => 100]);
        auth('admin')->logout();

        $this->post('/cart/'.$product->slug)->assertRedirect();
        ProductDailyStat::view($product);
        ProductDailyStat::view($product);
        app(DeferredCallbackCollection::class)->invoke();

        $row = ProductDailyStat::query()->where('product_id', $product->id)->sole();
        $this->assertSame([2, 1], [$row->views, $row->carts]);

        // Staff browsing the store are not counted.
        $this->actingAs($this->admin, 'admin');
        ProductDailyStat::view($product);
        app(DeferredCallbackCollection::class)->invoke();
        $this->assertSame(2, $row->fresh()->views);
    }

    public function test_analytics_show_funnel_products_customers_and_coupons(): void
    {
        $kit = Product::create(['name' => ['en' => 'Kit'], 'status' => 'published', 'regular_price' => 500]);
        $course = Product::create(['name' => ['en' => 'Course'], 'status' => 'published', 'regular_price' => 1000]);
        ProductDailyStat::create(['product_id' => $kit->id, 'date' => today()->toDateString(), 'views' => 40, 'carts' => 8]);
        ProductDailyStat::create(['product_id' => $course->id, 'date' => today()->toDateString(), 'views' => 60, 'carts' => 2]);

        $this->paid($kit, 500, 'old@example.com', now()->subDays(60)->toDateTimeString());
        $this->paid($kit, 500, 'old@example.com');
        $o = $this->paid($kit, 450, 'NEW@example.com');
        $coupon = Coupon::create(['code' => 'eid10', 'type' => 'percent', 'amount' => 10]);
        CouponUsage::create(['coupon_id' => $coupon->id, 'order_id' => $o->id, 'email' => 'new@example.com', 'discount' => 50]);
        Order::create(['status' => 'pending', 'total' => 1000, 'customer_email' => 'x@example.com']);

        $a = StoreAnalytics::between(today()->subDays(29), today());
        $funnel = $a->funnel();
        $this->assertSame([100, 10, 2], [$funnel['views'], $funnel['carts'], $funnel['paid']]);
        $this->assertSame(2.0, $funnel['conversion']);

        $products = $a->products();
        $this->assertSame(['Kit', 'Course'], array_column($products, 'name'));
        $this->assertSame([2, 950.0, 5.0], [$products[0]['orders'], $products[0]['revenue'], $products[0]['conversion']]);
        $this->assertSame(['Course'], array_column($a->viewedNotBought(), 'name'));

        $c = $a->customers();
        $this->assertSame([1, 450.0, 1, 500.0], [$c['new'], $c['new_revenue'], $c['returning'], $c['returning_revenue']]);
        $this->assertSame(50.0, $c['repeat_rate']);
        $this->assertSame('old@example.com', $a->topCustomers()[0]['email']);
        $this->assertSame([['code' => 'eid10', 'uses' => 1, 'discount' => 50.0, 'revenue' => 450.0]], $a->coupons());
        $this->assertSame('mobile', $a->devices()[0]['device']);

        $this->get('/admin/reports/analytics')->assertOk()->assertSee('Kit')->assertSee('EID10')->assertSee('old@example.com');
        $this->get('/admin/reports/sales')->assertOk();
        Livewire::test(AnalyticsPage::class)->call('sortBy', 'views')->assertOk()->callAction('export')->assertOk();
    }

    public function test_dashboard_lists_what_needs_attention(): void
    {
        $this->get('/admin')->assertOk()->assertSee('All caught up');

        $product = Product::create(['name' => ['en' => 'Kit'], 'status' => 'published', 'regular_price' => 100]);
        Review::create(['product_id' => $product->id, 'author_name' => 'R', 'rating' => 5, 'body' => 'Good']);
        Ticket::create(['name' => 'A', 'email' => 'a@example.com', 'subject' => 'Help']);
        Order::create(['status' => 'on_hold', 'total' => 10, 'customer_email' => 'h@example.com']);
        Cache::forget('dashboard.attention');

        $this->get('/admin')->assertOk()
            ->assertSee('Reviews to approve')
            ->assertSee('Support tickets waiting for a reply')
            ->assertSee('Orders on hold')
            ->assertDontSee('Failed webhook deliveries');

        // A staff member only sees what they can open.
        $editor = $this->makeUser('content-editor');
        $editor->toggleEmailAuthentication(true);
        $this->actingAs($editor, 'admin');
        $this->assertNotContains('Orders on hold', array_column(
            (fn () => $this->getViewData())->call(new NeedsAttention)['items'], 'label'));
    }

    public function test_orders_customers_and_products_export_as_csv(): void
    {
        $product = Product::create(['name' => ['bn' => 'অটোক্যাড', 'en' => 'AutoCAD'], 'sku' => 'AC-1', 'status' => 'published', 'regular_price' => 1000]);
        $this->paid($product, 1000, 'buyer@example.com', attributes: ['number' => 'SF-1001', 'customer_name' => '=HYPERLINK("x")']);
        $this->makeUser('customer', ['email' => 'buyer@example.com']);

        $csv = Livewire::test(ListOrders::class)->callAction('exportCsv')->assertOk();
        $this->assertSame("'=HYPERLINK(\"x\")", ExportCsvAction::cell('=HYPERLINK("x")'));
        $this->assertSame('-5', ExportCsvAction::cell(-5));

        $response = ExportCsvAction::stream('t.csv', ['a', 'b'], [['অটোক্যাড', ['x', 'y']]]);
        ob_start();
        $response->sendContent();
        $body = ob_get_clean();
        $this->assertSame("\xEF\xBB\xBFa,b\nঅটোক্যাড,x|y\n", $body);

        Livewire::test(ListUsers::class)->callAction('exportCsv')->assertOk();
        Livewire::test(ListProducts::class)->callAction('exportCsv')->assertOk();

        // Without the permission the button is hidden.
        $editor = $this->makeUser('content-editor');
        $editor->toggleEmailAuthentication(true);
        $this->actingAs($editor, 'admin');
        Livewire::test(ListProducts::class)->assertActionHidden('exportCsv')->assertActionHidden('importCsv');
    }

    public function test_products_import_from_csv(): void
    {
        $category = Category::create(['name' => ['en' => 'Courses'], 'slug' => 'courses']);
        $existing = Product::create(['name' => ['en' => 'AutoCAD'], 'sku' => 'AC-1', 'status' => 'published', 'regular_price' => 1000]);

        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "\xEF\xBB\xBF".implode("\n", [
            'sku,name_bn,name_en,regular_price,sale_price,status,categories',
            'AC-1,অটোক্যাড,,১২০০,900,,courses',
            ',রেভিট,Revit,"1,500",,,courses|unknown',
            ',,,100,,,',
            'X-9,Bad,,100,,flying,',
            '',
        ]));

        $dry = app(ProductCsv::class)->import($path, dryRun: true);
        $this->assertSame([1, 1, 2], [$dry['created'], $dry['updated'], $dry['skipped']]);
        $this->assertSame(1, Product::query()->count());

        $result = app(ProductCsv::class)->import($path);
        $this->assertSame([1, 1, 2], [$result['created'], $result['updated'], $result['skipped']]);
        $this->assertStringContainsString('Line 4', implode(' ', $result['errors']));
        $this->assertStringContainsString('unknown', implode(' ', $result['errors']));

        $existing->refresh();
        $this->assertSame(['en' => 'AutoCAD', 'bn' => 'অটোক্যাড'], $existing->name);
        $this->assertSame(['1200.00', '900.00', 'published'], [$existing->regular_price, $existing->sale_price, $existing->status]);
        $this->assertSame([$category->id], $existing->categories()->pluck('categories.id')->all());

        $revit = Product::query()->where('sku', null)->latest('id')->first();
        $this->assertSame(['draft', '1500.00'], [$revit->status, $revit->regular_price]);
        $this->assertNotEmpty($revit->slug);

        // The admin action reads an uploaded file.
        Livewire::test(ListProducts::class)
            ->callAction('importCsv', ['file' => UploadedFile::fake()->createWithContent('p.csv', "sku,regular_price\nAC-1,1100\n"), 'dry_run' => false])
            ->assertHasNoActionErrors()
            ->assertNotified();
        $this->assertSame('1100.00', $existing->fresh()->regular_price);
    }
}
