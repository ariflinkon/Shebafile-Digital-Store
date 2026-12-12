<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\HomePageSettings;
use App\Models\Page;
use App\Support\Settings;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

class HomeSectionsTest extends TestCase
{
    public function test_home_page_sections_can_be_reordered_hidden_edited_and_added(): void
    {
        $this->get('/?lang=en')->assertOk()->assertSeeInOrder(['Why thousands', 'Handy tools and resources', 'Who buys from ShebaFile']);

        app(Settings::class)->setGroup('home', ['sections' => [
            ['type' => 'home_tools', 'data' => ['heading' => ['bn' => 'টুলস', 'en' => 'Handy tools'], 'text' => ['bn' => '', 'en' => '']]],
            ['type' => 'rich_text', 'data' => ['content' => ['bn' => '<p>স্বাগতম</p>', 'en' => '<p>Welcome to our shop</p>']]],
            ['type' => 'home_why', 'data' => ['hidden' => true]],
        ]]);

        $this->get('/?lang=en')->assertOk()->assertSeeInOrder(['Handy tools', 'Welcome to our shop'])
            ->assertDontSee('Why thousands')->assertDontSee('Who buys from ShebaFile');

        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');
        $this->get('/admin/home-page')->assertOk();
        Livewire::test(HomePageSettings::class)->call('save')->assertHasNoFormErrors();
    }

    public function test_policy_pages_exist_and_are_linked_in_the_footer(): void
    {
        foreach (['refund-policy', 'privacy-policy', 'terms-and-conditions'] as $slug) {
            $this->assertTrue(Page::query()->where('slug', $slug)->where('placement', 'legal')->exists());
            $this->get('/'.$slug.'?lang=en')->assertOk();
        }
        $this->get('/?lang=en')->assertSee('/refund-policy', false)->assertSee('/privacy-policy', false)->assertSee('/terms-and-conditions', false);
    }
}
