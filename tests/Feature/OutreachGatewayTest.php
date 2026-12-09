<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\OutreachSettings;
use App\Filament\Resources\SmsDevices\Pages\CreateSmsDevice;
use App\Filament\Resources\SmsDevices\Pages\EditSmsDevice;
use App\Filament\Resources\SmsDevices\Pages\ListSmsDevices;
use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use App\Filament\Resources\SmsInbox\Pages\ListSmsInbox;
use App\Filament\Resources\SmsMessages\Pages\ListSmsMessages;
use App\Filament\Resources\SmsOptouts\Pages\ManageSmsOptouts;
use App\Models\MarketingMessage;
use App\Models\Order;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Models\SmsOptout;
use App\Services\Checkout\PaymentService;
use App\Services\Outreach\SmsGateway;
use App\Services\Outreach\WhatsappRunner;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class OutreachGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(now()->setTime(12, 0)); // outside quiet hours
        app(Settings::class)->setGroup('sms', ['enabled' => true, 'whatsapp_enabled' => true, 'marketing_footer' => ['bn' => '', 'en' => '']]);
    }

    protected function gateway(): SmsGateway
    {
        return app(SmsGateway::class);
    }

    /** Pair like the Android app does: code from the admin, then POST /pair. Returns the device token. */
    protected function pairPhone(array $attributes = []): array
    {
        $device = SmsDevice::create($attributes + ['name' => 'Office GP', 'channel' => 'sms', 'per_minute' => 6, 'per_day' => 200]);
        $code = $device->startPairing();
        $response = $this->postJson('/api/sms/v1/pair', ['code' => strtolower(str_replace('-', '', $code)), 'device_model' => 'Samsung A15', 'phone_number' => '01711000000', 'sim_slot' => 0])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('device.name', 'Office GP')->assertJsonPath('config.enabled', true);
        $this->postJson('/api/sms/v1/pair', ['code' => $code])->assertStatus(422)->assertJsonPath('error.code', 'BAD_CODE'); // single use

        return [$device->fresh(), $response->json('token')];
    }

    public function test_android_phone_pairs_claims_within_limits_and_reports(): void
    {
        [$device, $token] = $this->pairPhone(['per_minute' => 2]);
        $this->assertStringStartsWith('sfsms_', $token);
        $this->postJson('/api/sms/v1/heartbeat')->assertUnauthorized();

        $m = new MarketingMessage(['channel' => 'sms', 'recipient' => '01811111111']);
        $m->forceFill(['status' => 'sent'])->save();
        $first = $this->gateway()->queue('01811111111', 'Eid offer', 'marketing', ['related' => $m]);
        $this->gateway()->queue('01922222222', 'Second', 'marketing');
        $this->gateway()->queue('01633333333', 'Third', 'marketing');
        $this->gateway()->queue('01544444444', 'Renewal notice', 'transactional');
        $this->assertNull($this->gateway()->queue('123', 'bad number'));
        $this->assertSame('8801811111111', $first->to);

        $this->withToken($token)->postJson('/api/sms/v1/heartbeat', ['battery' => 64, 'charging' => true])->assertOk()->assertJsonPath('queued', 4);
        $this->assertSame(64, $device->fresh()->battery);

        // Per-minute limit 2: service notice first, then the oldest marketing.
        $claim = $this->withToken($token)->postJson('/api/sms/v1/messages/claim', ['max' => 5])->assertOk()->json('messages');
        $this->assertCount(2, $claim);
        $this->assertSame(['+8801544444444', '+8801811111111'], array_column($claim, 'to'));
        $this->assertSame([], $this->withToken($token)->postJson('/api/sms/v1/messages/claim')->json('messages'));

        $this->withToken($token)->postJson('/api/sms/v1/messages/report', ['reports' => [
            ['id' => $claim[1]['id'], 'status' => 'sent'],
            ['id' => $claim[1]['id'], 'status' => 'delivered'],
            ['id' => $claim[0]['id'], 'status' => 'failed', 'error' => 'RESULT_ERROR_NO_SERVICE'],
            ['id' => 'nope', 'status' => 'sent'],
        ]])->assertOk()->assertJsonPath('unknown', ['nope']);
        $this->assertSame('delivered', $first->fresh()->status);
        $retry = SmsMessage::query()->where('to', '8801544444444')->sole();
        $this->assertSame(['queued', 'RESULT_ERROR_NO_SERVICE'], [$retry->status, $retry->error]);
        $this->assertTrue($retry->send_after->isFuture()); // tried again in 2 minutes

        // A phone that never reports: its claims go back to the queue.
        $this->travel(2)->minutes();
        $taken = $this->withToken($token)->postJson('/api/sms/v1/messages/claim')->json('messages');
        $this->assertNotEmpty($taken);
        $this->travel(11)->minutes();
        $this->assertSame(count($taken), $this->gateway()->maintain()['released']);

        // Switched off in the admin: 403, unpaired: 401.
        $device->update(['is_active' => false]);
        $this->withToken($token)->postJson('/api/sms/v1/heartbeat')->assertForbidden();
        $device->forceFill(['is_active' => true, 'token_hash' => null])->save();
        $this->withToken($token)->postJson('/api/sms/v1/heartbeat')->assertUnauthorized();
    }

    public function test_stop_reply_opts_the_number_out_of_marketing_on_both_channels(): void
    {
        [, $token] = $this->pairPhone();
        $user = $this->makeUser('customer', ['phone' => '01811111111', 'phone_marketing_consent' => true]);
        $queued = $this->gateway()->queue('01811111111', 'Offer', 'marketing', ['channel' => 'whatsapp']);

        $this->withToken($token)->postJson('/api/sms/v1/inbox', ['messages' => [['from' => '+8801811111111', 'body' => 'বন্ধ']]])
            ->assertOk()->assertJsonPath('actions', ['unsubscribed']);
        $this->assertTrue(SmsOptout::query()->where('phone', '8801811111111')->exists());
        $this->assertSame('cancelled', $queued->fresh()->status);
        $this->assertFalse((bool) $user->fresh()->phone_marketing_consent);
        $this->assertNull($this->gateway()->queue('01811111111', 'Offer 2', 'marketing'));
        $this->assertNotNull($this->gateway()->queue('01811111111', 'Your ticket was answered', 'transactional'));

        $this->withToken($token)->postJson('/api/sms/v1/inbox', ['messages' => [['from' => '01811111111', 'body' => 'START']]])
            ->assertJsonPath('actions', ['resubscribed']);
        $this->assertFalse(SmsOptout::query()->exists());
    }

    public function test_quiet_hours_hold_marketing_but_not_send_now(): void
    {
        [, $token] = $this->pairPhone();
        app(Settings::class)->setGroup('marketing', ['quiet_start' => 22, 'quiet_end' => 9]);
        $held = $this->gateway()->queue('01811111111', 'Offer', 'marketing');
        $now = $this->gateway()->queue('01922222222', 'Offer', 'marketing', ['now' => true]);
        $this->travelTo(now()->setTime(23, 0));

        $ids = array_column($this->withToken($token)->postJson('/api/sms/v1/messages/claim')->json('messages'), 'id');
        $this->assertSame([$now->uuid], $ids);
        $this->assertSame('queued', $held->fresh()->status);
        $this->assertStringContainsString('Quiet hours', $this->gateway()->waitReason($held->fresh(), ['any' => true, 'marketing' => true]));
    }

    public function test_built_in_whatsapp_server_is_provisioned_links_and_reports_seen(): void
    {
        $device = SmsDevice::create(['name' => 'Office WhatsApp', 'channel' => 'whatsapp', 'runs_here' => true, 'per_minute' => 3, 'per_day' => 100]);
        $runner = app(WhatsappRunner::class);
        $this->assertSame([$device->id => 'starting'], $runner->tick());
        $config = json_decode(File::get($runner->dir($device).'/config.json'), true);
        $this->assertFileExists($runner->dir($device).'/enabled');
        $token = $config['token'];
        $this->assertSame(hash('sha256', $token), $device->fresh()->token_hash);

        // The Node server reports a QR while the admin waits, then the linked number.
        $device->update(['link_requested_at' => now()]);
        $this->withToken($token)->postJson('/api/sms/v1/whatsapp/link', ['state' => 'qr', 'qr' => '2@abc'])->assertOk()->assertJsonPath('want_link', true);
        $this->assertSame('qr', $device->fresh()->linkState());
        $this->withToken($token)->postJson('/api/sms/v1/whatsapp/link', ['state' => 'connected', 'phone' => '8801711000000'])->assertOk();
        $this->assertSame(['connected', '+8801711000000'], [$device->fresh()->linkState(), $device->fresh()->phone_number]);

        $m = new MarketingMessage(['channel' => 'whatsapp', 'recipient' => '01811111111']);
        $m->forceFill(['status' => 'sent'])->save();
        $this->gateway()->queue('01811111111', 'SMS only', 'marketing'); // not for the WhatsApp server
        $wa = $this->gateway()->queue('01811111111', "ঈদ অফার\nshebafile.com", 'marketing', ['channel' => 'whatsapp', 'related' => $m]);
        $claim = $this->withToken($token)->postJson('/api/sms/v1/messages/claim')->json('messages');
        $this->assertSame([[$wa->uuid, 'whatsapp']], array_map(fn ($c) => [$c['id'], $c['channel']], $claim));
        $this->withToken($token)->postJson('/api/sms/v1/messages/report', ['reports' => [['id' => $wa->uuid, 'status' => 'read']]])->assertOk();
        $this->assertNotNull($wa->fresh()->read_at);
        $this->assertNotNull($m->fresh()->opened_at);

        // Not on WhatsApp: no pointless retries.
        $other = $this->gateway()->queue('01922222222', 'Hi', 'marketing', ['channel' => 'whatsapp']);
        $this->withToken($token)->postJson('/api/sms/v1/messages/claim');
        $this->withToken($token)->postJson('/api/sms/v1/messages/report', ['reports' => [['id' => $other->uuid, 'status' => 'failed', 'error' => 'NOT_ON_WHATSAPP']]]);
        $this->assertSame('failed', $other->fresh()->status);

        // Switched off: the Node process sees "enabled" gone and stops.
        $device->update(['is_active' => false]);
        $runner->tick();
        $this->assertFileDoesNotExist($runner->dir($device).'/enabled');
        File::deleteDirectory(storage_path('app/whatsapp'));
    }

    public function test_paid_order_credits_the_messages_the_buyer_got(): void
    {
        [, $token] = $this->pairPhone();
        $sms = $this->gateway()->queue('01811111111', 'Offer', 'marketing');
        $this->withToken($token)->postJson('/api/sms/v1/messages/claim');
        $this->withToken($token)->postJson('/api/sms/v1/messages/report', ['reports' => [['id' => $sms->uuid, 'status' => 'sent']]]);

        $order = Order::create(['number' => '100200', 'status' => 'pending', 'customer_email' => 'a@example.com', 'customer_phone' => '+880 1811-111111', 'subtotal' => 500, 'total' => 500]);
        app(PaymentService::class)->markPaid($order, 'eps', 'EPS', 'T1');

        $this->assertSame($order->id, $sms->fresh()->order_id);
    }

    public function test_admin_screens_for_senders_outbox_replies_opt_outs_and_settings(): void
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');

        Livewire::test(CreateSmsDevice::class)
            ->fillForm(['channel' => 'sms', 'name' => 'Office GP', 'per_minute' => 6, 'per_day' => 200])
            ->call('create')->assertHasNoFormErrors();
        $phone = SmsDevice::sole();
        Livewire::test(ListSmsDevices::class)->assertCanSeeTableRecords([$phone])
            ->mountAction(TestAction::make('pair')->table($phone))->assertActionMounted(TestAction::make('pair')->table($phone));
        $this->assertNotNull($phone->fresh()->pairing_code_hash);
        $pair = SmsDeviceResource::pairAction()->record($phone->fresh())->getModalContent()->render();
        $this->assertStringContainsString('<svg', $pair);
        $this->assertStringContainsString(url('/'), $pair);
        $this->get(EditSmsDevice::getUrl(['record' => $phone]))->assertOk();

        $wa = SmsDevice::create(['name' => 'WA', 'channel' => 'whatsapp', 'runs_here' => true, 'link_state' => 'qr', 'link_qr' => '2@xyz', 'link_updated_at' => now()]);
        $link = SmsDeviceResource::linkAction()->record($wa)->getModalContent()->render();
        $this->assertStringContainsString('Linked devices', $link);
        $this->assertStringContainsString('<svg', $link);

        Livewire::test(ListSmsMessages::class)
            ->callAction('compose', ['channel' => 'sms', 'to' => '01811111111', 'body' => 'Hello from the admin'])->assertHasNoActionErrors();
        $msg = SmsMessage::sole();
        $this->assertSame(['transactional', true], [$msg->purpose, $msg->skip_quiet_hours]);
        Livewire::test(ListSmsMessages::class)->assertCanSeeTableRecords([$msg])
            ->callAction(TestAction::make('cancel')->table($msg));
        $this->assertSame('cancelled', $msg->fresh()->status);

        $this->get('/admin/sms-inbox')->assertOk();
        Livewire::test(ListSmsInbox::class)->assertOk();
        Livewire::test(ManageSmsOptouts::class)->callAction('create', ['phone' => '01922222222'])->assertHasNoActionErrors();
        $this->assertSame('8801922222222', SmsOptout::sole()->phone);

        Livewire::test(OutreachSettings::class)->fillForm(['enabled' => false, 'whatsapp_per_day' => '50'])->call('save')->assertHasNoFormErrors();
        $this->assertFalse(setting('sms.enabled'));
        $this->assertSame(50, setting('sms.whatsapp_per_day'));
        WhatsappRunner::cronCommand(); // shown on the settings page
        $this->get(OutreachSettings::getUrl())->assertOk()->assertSee('whatsapp-server/run.sh');
    }
}
