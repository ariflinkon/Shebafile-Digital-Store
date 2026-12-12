<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\MarketingSettings;
use App\Filament\Resources\Automations\Pages\ManageAutomations;
use App\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use App\Filament\Resources\MessageTemplates\Pages\ManageMessageTemplates;
use App\Filament\Resources\Segments\Pages\ManageSegments;
use App\Mail\MarketingEmail;
use App\Models\AbandonedCart;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use App\Models\Product;
use App\Models\Segment;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AdminMarketingScreensTest extends TestCase
{
    protected User $admin;

    protected MessageTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->admin = $this->makeUser('admin');
        $this->admin->toggleEmailAuthentication(true);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel('admin');

        $this->template = MessageTemplate::create(['name' => 'Newsletter', 'channel' => 'email',
            'subject' => ['bn' => 'নতুন প্রোডাক্ট', 'en' => 'New products'], 'body' => ['bn' => 'হ্যালো {name}', 'en' => 'Hi {name}']]);
    }

    public function test_automations_have_channel_tabs(): void
    {
        $sms = MessageTemplate::create(['name' => 'SMS', 'channel' => 'sms', 'body' => ['bn' => 'হ্যালো', 'en' => 'Hi']]);
        $email = Automation::create(['name' => 'Mail one', 'trigger' => 'cart_abandoned', 'channel' => 'email', 'template_id' => $this->template->id]);
        $text = Automation::create(['name' => 'Text one', 'trigger' => 'cart_abandoned', 'channel' => 'sms', 'template_id' => $sms->id]);

        Livewire::test(ManageAutomations::class)
            ->assertCanSeeTableRecords([$email, $text])
            ->set('activeTab', 'sms')->assertCanSeeTableRecords([$text])->assertCanNotSeeTableRecords([$email])
            ->set('activeTab', 'whatsapp')->assertCanNotSeeTableRecords([$email, $text]);
    }

    public function test_screens_render(): void
    {
        $product = Product::create(['name' => ['en' => 'Kit'], 'status' => 'published', 'regular_price' => 100]);
        Segment::create(['name' => 'Buyers', 'rules' => [['type' => 'bought_product', 'value' => [$product->id]]]]);
        $campaign = Campaign::create(['name' => 'Eid', 'channel' => 'email', 'template_id' => $this->template->id]);
        Automation::create(['name' => 'Cart', 'trigger' => 'cart_abandoned', 'channel' => 'email', 'template_id' => $this->template->id]);
        AbandonedCart::create(['token' => str_repeat('z', 40), 'email' => 'a@example.com', 'lines' => [['product_id' => $product->id, 'quantity' => 1]], 'value' => 100]);
        MarketingMessage::create(['campaign_id' => $campaign->id, 'channel' => 'email', 'recipient' => 'a@example.com', 'status' => 'failed', 'error' => 'SMTP down']);

        foreach (['/admin/campaigns', '/admin/automations', '/admin/message-templates', '/admin/segments', '/admin/abandoned-carts',
            '/admin/marketing-messages', '/admin/settings/marketing'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/abandoned-carts')->assertSee('Kit');
        $this->get('/admin/marketing-messages')->assertSee('SMTP down');
    }

    public function test_create_and_send_a_campaign(): void
    {
        $this->makeUser('customer', ['email_marketing_consent' => true]);
        $this->makeUser('customer', ['email_marketing_consent' => false]);

        Livewire::test(ManageCampaigns::class)
            ->callAction('create', ['name' => 'Puja offer', 'channel' => 'email', 'template_id' => $this->template->id, 'coupon_code' => 'PUJA'])
            ->assertHasNoActionErrors();
        $campaign = Campaign::sole();
        $this->assertSame('draft', $campaign->status);
        $this->assertSame($this->admin->id, $campaign->created_by);
        $this->assertStringStartsWith('puja-offer-', $campaign->utm_campaign);

        Livewire::test(ManageCampaigns::class)
            ->callAction(TestAction::make('sendNow')->table($campaign))
            ->assertHasNoActionErrors();

        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(1, $campaign->fresh()->recipients_count);
        Mail::assertSent(MarketingEmail::class, 1);
    }

    public function test_schedule_and_cancel(): void
    {
        $campaign = Campaign::create(['name' => 'Later', 'channel' => 'email', 'template_id' => $this->template->id]);

        Livewire::test(ManageCampaigns::class)
            ->callAction(TestAction::make('schedule')->table($campaign), ['scheduled_at' => now()->addDay()->format('Y-m-d H:i')])
            ->assertHasNoActionErrors();
        $this->assertSame('scheduled', $campaign->fresh()->status);

        $this->artisan('marketing:dispatch')->assertSuccessful();
        $this->assertSame('scheduled', $campaign->fresh()->status); // not yet

        Livewire::test(ManageCampaigns::class)->callAction(TestAction::make('cancel')->table($campaign))->assertHasNoActionErrors();
        $this->assertSame('cancelled', $campaign->fresh()->status);
    }

    public function test_segment_with_rules_and_template_test_send(): void
    {
        Livewire::test(ManageSegments::class)
            ->callAction('create', ['name' => 'Big spenders', 'match' => 'all', 'rules' => [['type' => 'total_spent_gte', 'value' => '5000']]])
            ->assertHasNoActionErrors();
        $this->assertEquals([['type' => 'total_spent_gte', 'value' => 5000]], Segment::where('name', 'Big spenders')->sole()->rules);

        Livewire::test(ManageMessageTemplates::class)
            ->callAction(TestAction::make('sendTest')->table($this->template), ['to' => 'me@example.com'])
            ->assertHasNoActionErrors();
        Mail::assertSent(MarketingEmail::class, fn ($m) => $m->hasTo('me@example.com') && str_contains($m->bodyHtml, 'Rahim'));
    }

    public function test_marketing_settings_save(): void
    {
        Livewire::test(MarketingSettings::class)
            ->set('data.sends_per_minute', '30')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertEquals(30, setting('marketing.sends_per_minute'));
    }

    public function test_marketing_screens_need_marketing_permissions(): void
    {
        $editor = $this->makeUser('content-editor');
        $editor->toggleEmailAuthentication(true);
        $this->actingAs($editor, 'admin');
        $this->get('/admin/campaigns')->assertForbidden();
        $this->get('/admin/settings/marketing')->assertForbidden();

        $manager = $this->makeUser('manager');
        $manager->toggleEmailAuthentication(true);
        $this->actingAs($manager, 'admin');
        $this->get('/admin/campaigns')->assertOk();
    }
}
