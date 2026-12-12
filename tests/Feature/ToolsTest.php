<?php

namespace Tests\Feature;

use App\Filament\Resources\Tools\Pages\CreateTool;
use App\Filament\Resources\Tools\Pages\EditTool;
use App\Models\Order;
use App\Models\Tool;
use App\Models\ToolSubscription;
use App\Services\Checkout\PaymentService;
use App\Services\Tools\ToolBundle;
use App\Services\Tools\ToolService;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ToolsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->setGroup('payments', ['test_gateway' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(ToolBundle::assetsDir('area-pro'));
        parent::tearDown();
    }

    protected function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bundle').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    public function test_tools_come_from_the_database_and_free_tools_need_sign_in(): void
    {
        $this->get('/tools')->assertOk()->assertSee(route('tools.show', 'income-tax'), false)->assertSee(route('tools.show', 'construction-cost'), false);

        // Guests see the sign-in card instead of the tool.
        $this->get('/tools/income-tax')->assertOk()->assertSee(__('tools.gate_title'))->assertDontSee('data-tool="income-tax"', false);

        $this->actingAs($this->makeUser());
        foreach (['land-converter', 'income-tax', 'age-calculator', 'taka-in-words'] as $slug) {
            $this->get('/tools/'.$slug)->assertOk()->assertSee('data-tool="'.$slug.'"', false);
        }
        $this->get('/tools/unknown')->assertNotFound();

        Tool::where('slug', 'age-calculator')->update(['is_active' => false]);
        $this->get('/tools/age-calculator')->assertNotFound();
    }

    public function test_a_tool_that_needs_no_sign_in_opens_for_guests(): void
    {
        Tool::where('slug', 'land-converter')->update(['requires_login' => false]);
        $this->get('/tools/land-converter')->assertOk()->assertSee('data-tool="land-converter"', false);
    }

    public function test_paid_tool_shows_the_summary_and_locks_the_details_until_bought(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);
        $tool = Tool::where('slug', 'construction-cost')->firstOrFail();

        $this->get('/tools/construction-cost')->assertOk()
            ->assertSee('id="t-c-total"', false)          // free summary
            ->assertSee(__('tools.locked_title'))
            ->assertSee('value="unlock"', false)
            ->assertSee('value="plan:'.$tool->plans->first()->id.'"', false)
            ->assertDontSee('data-shares', false);        // breakdown rates are not in the page

        // Buy the one-time unlock: a pending order goes to the gateway.
        $this->post(route('tools.buy', $tool), ['option' => 'unlock'])->assertRedirectContains('/payment/test/');
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->assertSame('tools', $order->created_via);
        $this->assertSame('50.00', $order->total);
        $this->assertSame(ToolService::UNLOCK, $order->items->first()->kind);
        $this->assertNull($order->items->first()->product_id);

        app(PaymentService::class)->markPaid($order->fresh(), 'test', 'Test');

        $this->get('/tools/construction-cost')->assertOk()->assertSee('data-shares', false)->assertDontSee(__('tools.locked_title'));
        $access = app(ToolService::class)->access($tool, $user);
        $this->assertSame('unlock', $access['kind']);
        $this->assertTrue($access['until']->between(now()->addHours(23), now()->addHours(25)));

        // A refund takes the access away.
        $order->fresh()->update(['status' => 'refunded']);
        $this->assertNull(app(ToolService::class)->access($tool, $user));
    }

    public function test_a_second_plan_starts_when_the_first_one_ends(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);
        $tool = Tool::where('slug', 'loan-emi')->firstOrFail();
        $plan = $tool->plans->firstWhere('months', 1);

        foreach ([1, 2] as $i) {
            $this->post(route('tools.buy', $tool), ['option' => 'plan:'.$plan->id])->assertRedirect();
            app(PaymentService::class)->markPaid(Order::latest('id')->firstOrFail(), 'test', 'Test');
        }

        $subs = ToolSubscription::where('user_id', $user->id)->orderBy('id')->get();
        $this->assertCount(2, $subs);
        $this->assertTrue($subs[1]->starts_at->equalTo($subs[0]->ends_at));
        $this->assertSame('plan', app(ToolService::class)->access($tool, $user)['kind']);
        $this->get('/tools/loan-emi')->assertOk()->assertSee('id="t-e-sched"', false);

        // A plan of another tool or an unknown option is refused.
        $other = Tool::where('slug', 'construction-cost')->firstOrFail();
        $this->post(route('tools.buy', $other), ['option' => 'plan:'.$plan->id])->assertNotFound();
        $this->post(route('tools.buy', $other), ['option' => 'forever'])->assertSessionHasErrors('option');
        $this->post(route('tools.buy', Tool::where('slug', 'income-tax')->first()), ['option' => 'unlock'])->assertNotFound();
    }

    public function test_guests_cannot_buy(): void
    {
        $this->post(route('tools.buy', 'construction-cost'), ['option' => 'unlock'])->assertRedirect(route('login'));
        $this->assertSame(0, Order::count());
    }

    public function test_bundle_import_keeps_premium_html_for_buyers_and_skips_unsafe_files(): void
    {
        $path = $this->zip([
            'area-pro/tool.json' => json_encode(['slug' => 'area-pro', 'name' => ['bn' => 'এরিয়া প্রো', 'en' => 'Area Pro'], 'type' => 'paid', 'unlock_price' => 100, 'plans' => ['1' => 99, '6' => 449], 'icon' => 'ruler']),
            'area-pro/index.html' => '<div id="area-free"><img src="{{assets}}/logo.png"></div>',
            'area-pro/premium.html' => '<div id="area-secret">Premium table</div>',
            'area-pro/script.js' => 'window.areaReady = true;',
            'area-pro/logo.png' => 'PNG',
            'area-pro/shell.php' => '<?php echo 1;',
        ]);

        $tool = app(ToolBundle::class)->import($path);
        $this->assertSame('bundle', $tool->source);
        $this->assertFalse($tool->is_active);
        $this->assertCount(2, $tool->plans);
        $this->assertFileExists(ToolBundle::assetsDir('area-pro').'/logo.png');
        $this->assertFileDoesNotExist(ToolBundle::assetsDir('area-pro').'/shell.php');

        $tool->update(['is_active' => true]);
        $this->actingAs($this->makeUser());
        $this->get('/tools/area-pro')->assertOk()->assertSee('id="area-free"', false)->assertSee('/uploads/tools/area-pro/logo.png', false)
            ->assertSee('window.areaReady', false)->assertDontSee('area-secret', false)->assertSee(__('tools.locked_title'));

        // Exported bundle has the same files with the {{assets}} placeholder back.
        $zip = new ZipArchive;
        $zip->open(app(ToolBundle::class)->export($tool->fresh('plans')));
        $this->assertStringContainsString('{{assets}}/logo.png', $zip->getFromName('index.html'));
        $this->assertSame('PNG', $zip->getFromName('logo.png'));
        $this->assertEquals(449, json_decode($zip->getFromName('tool.json'), true)['plans']['6']);
    }

    public function test_bundle_with_unsafe_paths_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        app(ToolBundle::class)->import($this->zip(['tool.json' => '{"slug":"x","name":{"en":"X"}}', 'index.html' => 'x', '../evil.png' => 'x']));
    }

    public function test_bundle_cannot_take_over_a_built_in_tool(): void
    {
        $this->expectExceptionMessage('built-in');
        app(ToolBundle::class)->import($this->zip(['tool.json' => '{"slug":"income-tax","name":{"en":"X"}}', 'index.html' => 'x']));
    }

    public function test_footer_lists_featured_tools(): void
    {
        $this->get('/')->assertOk()->assertSee('class="ftools"', false)->assertSee(route('tools.show', 'construction-cost'), false)
            ->assertSee(__('tools.footer_all'));
    }

    public function test_admin_manages_tools(): void
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        $this->get('/admin/tools')->assertOk()->assertSee('construction-cost')->assertSee('Import tool bundle');
        $this->get('/admin/tools/construction-cost/edit')->assertOk()->assertSee('rate_standard');

        Livewire::test(CreateTool::class)
            ->fillForm(['source' => 'bundle', 'name' => ['bn' => 'জিপিএ', 'en' => 'GPA calculator'], 'slug' => 'gpa-calculator', 'type' => 'free', 'icon' => 'cap',
                'code' => ['markup' => '<div id="gpa"></div>']])
            ->call('create')->assertHasNoFormErrors();
        $tool = Tool::where('slug', 'gpa-calculator')->firstOrFail();
        $this->assertSame('<div id="gpa"></div>', $tool->code['markup']);

        Livewire::test(EditTool::class, ['record' => 'construction-cost'])
            ->fillForm(['unlock_price' => 75, 'config' => ['rate_good' => '3500']])
            ->call('save')->assertHasNoFormErrors();
        $cost = Tool::where('slug', 'construction-cost')->first();
        $this->assertSame('75.00', $cost->unlock_price);
        $this->assertSame('3500', $cost->setting('rate_good'));
    }
}
