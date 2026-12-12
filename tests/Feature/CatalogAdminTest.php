<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Slug;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogAdminTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser('admin');
        $this->admin->toggleEmailAuthentication(true);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel('admin');
    }

    public function test_page_slugs_keep_bangla_but_product_slugs_are_english_and_unique(): void
    {
        $this->assertSame('৩৩০০-কম্পিউটার-ফাইল', Slug::make('৩৩০০+ কম্পিউটার & ফাইল!'));
        $this->assertSame('revit-bim-course', Slug::make('Revit BIM  Course'));

        $a = Product::create(['name' => ['bn' => 'অটোক্যাড কোর্স']]);
        $b = Product::create(['name' => ['bn' => 'অটোক্যাড কোর্স']]);
        $this->assertMatchesRegularExpression(Slug::ASCII_PATTERN, $a->slug);
        $this->assertSame($a->slug.'-2', $b->slug);

        $c = Product::create(['name' => ['bn' => 'অটোক্যাড', 'en' => 'AutoCAD Pro Course'], 'slug' => 'অটোক্যাড']);
        $this->assertSame('autocad-pro-course', $c->slug);
    }

    public function test_sale_price_applies_only_inside_its_dates(): void
    {
        $product = Product::create(['name' => ['en' => 'Pack'], 'regular_price' => 1000, 'sale_price' => 600]);
        $this->assertTrue($product->isOnSale());
        $this->assertSame(600.0, $product->price());
        $this->assertSame(40, $product->discountPercent());

        $product->update(['sale_ends_at' => now()->subDay()]);
        $this->assertFalse($product->isOnSale());
        $this->assertSame(1000.0, $product->price());
    }

    public function test_new_orders_get_a_running_number(): void
    {
        $order = Order::create(['total' => 500, 'customer_email' => 'a@example.com']);
        $this->assertSame('SF'.(100000 + $order->id), $order->fresh()->number);
    }

    public function test_catalog_and_order_screens_render(): void
    {
        $category = Category::create(['name' => ['bn' => 'কোর্স']]);
        $product = Product::create(['name' => ['bn' => 'টেস্ট প্রোডাক্ট'], 'regular_price' => 300, 'status' => 'published']);
        $product->categories()->attach($category);
        $order = Order::create(['total' => 300, 'subtotal' => 300, 'status' => 'completed', 'customer_name' => 'Rahim']);
        $order->items()->create(['product_id' => $product->id, 'name' => 'টেস্ট প্রোডাক্ট', 'unit_price' => 300, 'total' => 300]);

        foreach (['/admin/products', "/admin/products/{$product->id}/edit", '/admin/products/create',
            '/admin/categories', '/admin/tags', '/admin/orders', "/admin/orders/{$order->id}"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/orders')->assertSee('টেস্ট প্রোডাক্ট');
    }

    public function test_admin_can_create_and_edit_a_product(): void
    {
        $category = Category::create(['name' => ['en' => 'Templates']]);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => ['bn' => 'এক্সেল টেমপ্লেট', 'en' => 'Excel templates'],
                'regular_price' => 500,
                'sale_price' => 299,
                'status' => 'published',
                'visibility' => 'catalog_search',
                'type' => 'download',
                'access_type' => 'lifetime',
                'categories' => [$category->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::firstOrFail();
        $this->assertSame('excel-templates', $product->slug); // the English name gives the URL when present
        $this->assertSame($this->admin->id, $product->created_by);
        $this->assertNotNull($product->published_at);
        $this->assertTrue($product->categories->contains($category));

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['sale_price' => 600]) // higher than regular price
            ->call('save')
            ->assertHasFormErrors(['sale_price']);
    }

    public function test_status_change_is_recorded_as_an_order_note(): void
    {
        $order = Order::create(['total' => 300, 'status' => 'pending']);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('changeStatus', ['status' => 'completed', 'note' => 'Paid by bKash'])
            ->assertHasNoActionErrors();

        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertStringContainsString('Paid by bKash', $order->notes()->first()->note);
    }

    public function test_support_staff_can_view_but_not_edit_products(): void
    {
        $support = $this->makeUser('support');
        $support->toggleEmailAuthentication(true);
        $product = Product::create(['name' => ['en' => 'Pack']]);

        $this->actingAs($support, 'admin');
        $this->get('/admin/products')->assertOk();
        $this->get("/admin/products/{$product->id}/edit")->assertForbidden();
        $this->get('/admin/orders')->assertOk();
    }
}
