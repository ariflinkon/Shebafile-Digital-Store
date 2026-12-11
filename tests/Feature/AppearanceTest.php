<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\AppearanceSettings;
use App\Models\Menu;
use App\Models\Product;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('uploads/fonts/inter'));
        parent::tearDown();
    }

    public function test_fonts_and_text_size_are_set_in_the_admin_and_self_hosted(): void
    {
        Http::fake([
            'fonts.googleapis.com/*' => Http::response("@font-face{font-family:'Inter';src:url(https://fonts.gstatic.com/s/inter/v1/a.woff2) format('woff2')}"),
            'fonts.gstatic.com/*' => Http::response('WOFF2DATA'),
        ]);
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        $this->get('/admin/settings/appearance')->assertOk();
        Livewire::test(AppearanceSettings::class)
            ->fillForm(['font_en' => 'Inter', 'font_bn' => 'Anek Bangla', 'body_size' => 17, 'heading_scale' => 110, 'body_weight' => 400, 'heading_weight' => 800])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('/uploads/fonts/inter/font.css', setting('appearance.font_en_css'));
        $this->assertStringContainsString('url(0.woff2)', File::get(public_path('uploads/fonts/inter/font.css')));
        $this->get('/')->assertOk()
            ->assertSee('<link rel="stylesheet" href="/uploads/fonts/inter/font.css">', false)
            ->assertSee('--f:"Inter","Anek Bangla"', false)->assertSee('--fs:17px', false)->assertSee('--hw:800', false)
            ->assertDontSee('plus-jakarta-sans-latin.woff2', false);
    }

    public function test_plain_sub_links_open_as_a_mega_panel_not_a_hover_dropdown(): void
    {
        $main = Menu::query()->where('location', 'main')->firstOrFail();
        $items = $main->items;
        $items[1]['children'] = [['type' => 'url', 'url' => '/shop?q=autocad', 'label' => ['en' => 'AutoCAD courses', 'bn' => 'অটোক্যাড']]];
        $main->update(['items' => $items]);

        $this->get('/?lang=en')->assertOk()->assertSee('class="megain m-links"', false)->assertSee('AutoCAD courses')
            ->assertDontSee('<div class="mdd">', false);
    }

    public function test_order_form_layouts_and_linked_offers(): void
    {
        $product = Product::create(['name' => ['en' => 'Main course'], 'status' => 'published', 'regular_price' => 500]);
        $bump = Product::create(['name' => ['en' => 'Extra workbook'], 'status' => 'published', 'regular_price' => 200]);
        $fbt = Product::create(['name' => ['en' => 'Template pack'], 'status' => 'published', 'regular_price' => 300]);
        $product->relatedProducts()->attach($bump->id, ['type' => 'order_bump', 'special_price' => 99]);
        $product->relatedProducts()->attach($fbt->id, ['type' => 'frequently_bought', 'offer_text' => json_encode(['en' => 'Save 50 together'])]);
        app(Settings::class)->setGroup('checkout', ['field_note' => 'optional']);

        $html = $this->get('/'.$product->slug.'?lang=en')->assertOk()->getContent();
        $order = substr($html, strpos($html, 'id="order"'));
        // Classic: two columns, offers inside the form, both posted as bumps[].
        $this->assertStringContainsString('class="ic-co two"', $order);
        $this->assertStringContainsString('Extra workbook', $order);
        $this->assertStringContainsString('Save 50 together', $order);
        $this->assertSame(2, substr_count($order, 'name="bumps[]"'));
        $this->assertStringNotContainsString('id="together"', $html);

        app(Settings::class)->setGroup('checkout', ['layout_desktop' => 'button_last', 'layout_mobile' => 'summary_first', 'bump_style' => 'compact', 'bump_heading' => ['en' => 'Grab this deal']]);
        $order = substr($html = $this->get('/'.$product->slug.'?lang=en')->getContent(), strpos($html, 'id="order"'));
        $this->assertStringContainsString('class="ic-co"', $order);
        $this->assertStringContainsString('Grab this deal', $order);
        $this->assertStringContainsString('of-compact', $order);
        // Button: last on computers (7), after summary and fields on phones (6).
        $this->assertMatchesRegularExpression('/style="--od:7;--om:6">\s*<button/', $order);

        // A product can pick its own layout.
        $product->update(['meta' => ['checkout_layout' => 'classic']]);
        $this->assertStringContainsString('class="ic-co two"', $this->get('/'.$product->slug.'?lang=en')->getContent());
        $this->assertTrue(Menu::query()->where('location', 'main')->exists());
    }
}
