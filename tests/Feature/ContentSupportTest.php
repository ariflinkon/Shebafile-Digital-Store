<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\SupportSettings;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\NotFoundLog;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketReceived;
use App\Notifications\TicketReplied;
use App\Notifications\TicketWaiting;
use App\Support\Blocks\BlockResolver;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

class ContentSupportTest extends TestCase
{
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        // Stand-in storefront views (the real ones come with the design).
        View::prependLocation(base_path('tests/Fixtures/views'));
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

    protected function blocks(): array
    {
        return [
            'a' => ['type' => 'hero', 'data' => ['heading' => ['bn' => 'স্বাগতম', 'en' => 'Welcome'], 'button_url' => '/shop']],
            'b' => ['type' => 'faq', 'data' => ['items' => [['question' => ['bn' => 'প্রশ্ন?', 'en' => 'Question?'], 'answer' => ['en' => 'Answer']]]]],
            'c' => ['type' => 'products', 'data' => ['source' => 'manual', 'product_ids' => [(string) $this->product->id]]],
            'd' => ['type' => 'countdown', 'data' => ['heading' => ['en' => 'Ends soon'], 'ends_at' => now()->subDay()->toDateTimeString()]],
            'e' => ['type' => 'video', 'data' => ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'hidden' => true]],
            'f' => ['type' => 'video', 'data' => ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3', 'anchor' => 'Demo']],
            'g' => ['type' => 'unknown', 'data' => []],
        ];
    }

    public function test_block_resolver(): void
    {
        $blocks = app(BlockResolver::class)->resolve($this->blocks(), locale: 'en');

        $this->assertSame(['hero', 'faq', 'products', 'video'], array_column($blocks, 'type'));
        $this->assertSame('Welcome', $blocks[0]['data']['heading']);
        $this->assertSame('Question?', $blocks[1]['data']['items'][0]['question']);
        $this->assertSame('Invoice app', $blocks[2]['data']['products']->first()->name['en']);
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $blocks[3]['data']['embed_url']);
        $this->assertSame('demo', $blocks[3]['id']);
        $this->assertSame('স্বাগতম', app(BlockResolver::class)->resolve($this->blocks(), locale: 'bn')[0]['data']['heading']);
        // Product landing sections never list the product itself.
        $this->assertSame(['hero', 'faq', 'video'], array_column(app(BlockResolver::class)->resolve($this->blocks(), $this->product), 'type'));
    }

    public function test_pages_are_served_at_their_slug_without_hiding_routes(): void
    {
        $page = Page::create(['title' => ['bn' => 'আমাদের সম্পর্কে', 'en' => 'About us'], 'status' => 'published', 'blocks' => $this->blocks()]);
        $this->assertSame('about-us', $page->slug);
        Page::create(['title' => ['en' => 'Draft'], 'slug' => 'secret', 'status' => 'draft']);

        $this->get('/about-us?lang=en')->assertOk()->assertSee('About us')->assertSee('[hero][faq][products][video]', false);
        $this->get('/secret')->assertNotFound();
        $this->get('/no-such-page')->assertNotFound();
        $this->assertSame(1, NotFoundLog::query()->where('path', '/no-such-page')->count());
        $this->post('/about-us')->assertStatus(405);

        // Renamed: the old address redirects.
        $page->update(['slug' => 'about']);
        $this->get('/about-us')->assertRedirect(url('/about'));

        // A page cannot take an address the store uses.
        $this->admin();
        Livewire::test(CreatePage::class)
            ->fillForm(['title' => ['en' => 'Cart'], 'slug' => 'cart', 'status' => 'published', 'template' => 'default'])
            ->call('create')->assertHasFormErrors(['slug']);
        Livewire::test(CreatePage::class)
            ->fillForm(['title' => ['en' => 'Refund policy'], 'slug' => '', 'status' => 'published', 'template' => 'default', 'placement' => 'legal',
                'blocks' => [['type' => 'hero', 'data' => ['heading' => ['bn' => '', 'en' => 'Refunds'], 'style' => 'light']]]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame('Refunds', collect(Page::query()->where('slug', 'refund-policy')->sole()->blocks)->first()['data']['heading']['en']);
        $this->get('/refund-policy')->assertOk()->assertSee('[hero]', false);
    }

    public function test_blog(): void
    {
        $category = PostCategory::create(['name' => ['en' => 'Tutorials']]);
        $post = Post::create(['title' => ['en' => 'How to use Excel'], 'post_category_id' => $category->id, 'status' => 'published',
            'body' => ['en' => '<p>'.str_repeat('word ', 450).'</p>'], 'product_ids' => [$this->product->id]]);
        Post::create(['title' => ['en' => 'Coming later'], 'status' => 'scheduled', 'published_at' => now()->addDay()]);
        Post::create(['title' => ['en' => 'Unfinished'], 'status' => 'draft']);

        $this->assertSame(3, $post->reading_minutes);
        $this->get('/blog')->assertOk()->assertSee('How to use Excel')->assertDontSee('Coming later')->assertDontSee('Unfinished');
        $this->get('/blog/category/tutorials')->assertOk()->assertSee('How to use Excel');
        $this->get('/blog/how-to-use-excel?lang=en')->assertOk()->assertSee('Invoice app');
        $this->assertSame(1, $post->fresh()->views);
        $this->get('/blog/coming-later')->assertNotFound();

        $xml = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString(url('/blog/how-to-use-excel'), $xml);
        $this->assertStringNotContainsString('coming-later', $xml);

        app(Settings::class)->setGroup('features', ['blog' => false]);
        $this->get('/blog')->assertNotFound();
    }

    public function test_help_center(): void
    {
        $category = HelpCategory::create(['name' => ['bn' => 'ডাউনলোড', 'en' => 'Downloads']]);
        $article = HelpArticle::create(['help_category_id' => $category->id, 'title' => ['en' => 'Where is my download link?'],
            'body' => ['en' => '<p>Check the e-mail we sent after payment.</p>']]);
        HelpArticle::create(['help_category_id' => $category->id, 'title' => ['en' => 'Hidden draft'], 'status' => 'draft']);

        $this->assertSame('/help/downloads/where-is-my-download-link', parse_url($article->url(), PHP_URL_PATH));
        $this->get('/help?lang=en')->assertOk()->assertSee('Downloads')->assertSee('Where is my download link?');
        $this->get('/help/downloads?lang=en')->assertOk()->assertDontSee('Hidden draft');
        $this->get($article->url())->assertOk()->assertSee('Check the e-mail');
        $this->get('/help/downloads/hidden-draft')->assertNotFound();
        $this->getJson('/help/search?q=e-mail')->assertOk()->assertJsonPath('data.0.url', $article->url());

        $this->postJson('/help/article/'.$article->id.'/feedback', ['helpful' => true])->assertOk();
        $this->postJson('/help/article/'.$article->id.'/feedback', ['helpful' => false])->assertOk(); // same visitor: counted once
        $this->assertSame([1, 0], [$article->fresh()->helpful_yes, $article->fresh()->helpful_no]);

        // Moving the article to another category keeps the old link working.
        $other = HelpCategory::create(['name' => ['en' => 'Payments']]);
        $article->update(['help_category_id' => $other->id]);
        $this->get('/help/downloads/where-is-my-download-link')->assertRedirect(url('/help/payments/where-is-my-download-link'));
        $this->assertStringContainsString('/help/payments/where-is-my-download-link', $this->get('/sitemap.xml')->getContent());
    }

    public function test_guest_ticket_conversation(): void
    {
        Storage::fake('local');
        app(Settings::class)->setGroup('support', ['notify_email' => 'team@shebafile.test']);

        $this->post('/support', ['name' => 'Bot', 'email' => 'bot@example.com', 'subject' => 'Spam', 'category' => 'other',
            'message' => 'Buy cheap things now', 'website' => 'x'])->assertSessionHasErrors('website');

        $response = $this->post('/support', [
            'name' => 'Rina Akter', 'email' => 'Rina@Example.com', 'subject' => 'Payment taken, no download', 'category' => 'payment',
            'message' => 'I paid with bKash but did not get the e-mail.',
            'attachments' => [UploadedFile::fake()->image('receipt.png')],
        ]);
        $ticket = Ticket::sole();
        $response->assertRedirect($ticket->privateUrl());
        $this->assertSame('rina@example.com', $ticket->email);
        $this->assertSame('high', $ticket->priority);
        Notification::assertSentOnDemand(TicketReceived::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'rina@example.com');
        Notification::assertSentOnDemand(TicketWaiting::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'team@shebafile.test');

        // Only the private link (or the owner's account) opens it.
        $this->get('/support/tickets/'.$ticket->number)->assertNotFound();
        $this->get('/support/tickets/'.$ticket->number.'?token=wrong')->assertNotFound();
        $this->get($ticket->privateUrl())->assertOk()->assertSee('did not get the e-mail');
        $message = $ticket->messages()->first();
        $this->get(route('support.attachment', [$ticket, $message, 0, 'token' => $ticket->access_token]))->assertDownload('receipt.png');

        // Staff reply (e-mailed) and an internal note (never shown to the customer).
        $this->admin('support');
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('reply', ['body' => 'We have sent the link again.', 'status' => 'answered'])->assertHasNoActionErrors()
            ->callAction('note', ['body' => 'EPS showed success at 10:02'])->assertHasNoActionErrors();
        $ticket->refresh();
        $this->assertSame('answered', $ticket->status);
        $this->assertNotNull($ticket->assigned_to);
        Notification::assertSentOnDemand(TicketReplied::class);
        $this->get($ticket->privateUrl())->assertSee('sent the link again')->assertDontSee('EPS showed success');

        // The customer answers: the ticket is waiting for us again.
        $this->post(route('support.reply', $ticket), ['message' => 'Got it, thanks!', 'token' => $ticket->access_token])->assertRedirect();
        $this->assertSame('open', $ticket->fresh()->status);

        // Answered tickets close after the quiet period.
        $ticket->refresh()->update(['status' => 'answered', 'last_reply_at' => now()->subDays(8)]);
        $this->artisan('support:close-stale')->assertSuccessful();
        $this->assertSame('closed', $ticket->fresh()->status);
    }

    public function test_customer_tickets_in_account(): void
    {
        $user = $this->makeUser('customer', ['name' => 'Karim Ahmed']);
        $this->actingAs($user)->post('/support', ['subject' => 'License not working', 'category' => 'license', 'message' => 'It says the key is invalid.'])
            ->assertRedirect();
        $ticket = Ticket::sole();
        $this->assertSame($user->id, $ticket->user_id);
        $this->actingAs($user)->get('/support/tickets/'.$ticket->number)->assertOk();
        $this->actingAs($user)->get('/account/tickets')->assertOk()->assertSee('License not working');

        $this->actingAs($this->makeUser('customer'))->get('/support/tickets/'.$ticket->number)->assertNotFound();

        app(Settings::class)->setGroup('support', ['allow_guests' => false]);
        auth('web')->logout();
        $this->post('/support', ['name' => 'X', 'email' => 'x@example.com', 'subject' => 'Hello there', 'category' => 'other', 'message' => 'Long enough message'])
            ->assertForbidden();
    }

    public function test_admin_content_and_support_screens(): void
    {
        $ticket = Ticket::create(['name' => 'Rina', 'email' => 'rina@example.com', 'subject' => 'Need help']);
        $ticket->messages()->create(['body' => 'Hello']);
        Page::create(['title' => ['en' => 'About'], 'status' => 'published']);
        $this->admin();

        foreach (['/admin/pages', '/admin/pages/create', '/admin/posts', '/admin/posts/create', '/admin/post-categories',
            '/admin/help-articles', '/admin/help-articles/create', '/admin/help-categories', '/admin/tickets',
            '/admin/tickets/'.$ticket->id, '/admin/settings/support', '/admin/products/'.$this->product->id.'/edit'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/tickets')->assertSee('Need help');

        Livewire::test(SupportSettings::class)->set('data.auto_close_days', '3')->call('save')->assertHasNoErrors();
        $this->assertSame(3, setting('support.auto_close_days'));

        $this->admin('content-editor');
        $this->get('/admin/pages')->assertOk();
        $this->get('/admin/tickets')->assertForbidden();
        $this->admin('support');
        $this->get('/admin/tickets')->assertOk();
        $this->get('/admin/pages')->assertForbidden();
    }
}
