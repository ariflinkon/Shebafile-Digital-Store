<?php

namespace Tests\Feature;

use App\Filament\Resources\Media\Pages\ListMedia;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\MediaItem;
use App\Models\Order;
use App\Services\Media\MediaLibrary;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');
    }

    public function test_sync_indexes_public_uploads_but_skips_thumbnails_fonts_and_code(): void
    {
        $disk = Storage::disk('uploads');
        $disk->put('products/cover.jpg', UploadedFile::fake()->image('cover.jpg', 300, 200)->getContent());
        $disk->put('pages/guide.pdf', '%PDF-1.4');
        $disk->put('_thumbs/240/products/cover.jpg.webp', 'x');
        $disk->put('fonts/inter/font.css', 'x');
        $disk->put('evil.php', '<?php');

        $this->assertSame(2, app(MediaLibrary::class)->sync());
        $image = MediaItem::query()->where('path', 'products/cover.jpg')->firstOrFail();
        $this->assertSame('image', $image->type);
        $this->assertSame([300, 200], [$image->width, $image->height]);
        $this->assertSame('document', MediaItem::query()->where('path', 'pages/guide.pdf')->value('type'));
        $this->assertSame(0, app(MediaLibrary::class)->sync());
    }

    public function test_blocked_extensions_are_refused(): void
    {
        $this->assertFalse(MediaLibrary::allowed('shell.php'));
        $this->assertFalse(MediaLibrary::allowed('photo.php.jpg'));
        $this->assertFalse(MediaLibrary::allowed('.htaccess'));
        $this->assertFalse(MediaLibrary::allowed('x.svg'));
        $this->assertTrue(MediaLibrary::allowed('Report 2026.pdf'));
        $this->assertTrue(MediaLibrary::allowed('pack.zip'));
    }

    public function test_delete_moves_to_trash_and_permanent_delete_removes_the_file(): void
    {
        $item = app(MediaLibrary::class)->store(UploadedFile::fake()->create('Price List.pdf', 20, 'application/pdf'));
        $this->assertStringStartsWith('media/'.now()->format('Y/m').'/price-list', $item->path);
        Storage::disk('uploads')->assertExists($item->path);

        Livewire::test(ListMedia::class)->assertCanSeeTableRecords([$item])
            ->callAction(TestAction::make('delete')->table($item));
        $this->assertSoftDeleted($item);
        Storage::disk('uploads')->assertExists($item->path);

        Livewire::test(ListMedia::class)->set('activeTab', 'trash')->assertCanSeeTableRecords([$item])
            ->callAction(TestAction::make('restore')->table($item));
        $this->assertNotSoftDeleted($item);

        $item->delete();
        Livewire::test(ListMedia::class)->set('activeTab', 'trash')
            ->callAction(TestAction::make('forceDelete')->table($item));
        $this->assertDatabaseMissing('media_items', ['id' => $item->id]);
        Storage::disk('uploads')->assertMissing($item->path);
    }

    public function test_orders_go_to_the_trash_tab_and_can_be_restored(): void
    {
        $order = Order::create(['status' => 'completed', 'currency' => 'BDT', 'subtotal' => 100, 'total' => 100, 'customer_name' => 'A', 'customer_email' => 'a@example.com']);

        Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$order])
            ->callAction(TestAction::make('delete')->table($order));
        $this->assertSoftDeleted($order);

        Livewire::test(ListOrders::class)->assertCanNotSeeTableRecords([$order])
            ->set('activeTab', 'trash')->assertCanSeeTableRecords([$order])
            ->callAction(TestAction::make('restore')->table($order));
        $this->assertNotSoftDeleted($order);
    }
}
