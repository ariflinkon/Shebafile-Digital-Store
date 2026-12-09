<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\ChannelReportsPage;
use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use App\Marketing\Links;
use App\Models\MarketingMessage;
use App\Models\Order;
use App\Services\Reports\ChannelReport;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

class ChannelReportsTest extends TestCase
{
    protected function message(string $channel, array $attributes = []): MarketingMessage
    {
        return MarketingMessage::create($attributes + ['channel' => $channel, 'recipient' => $channel === 'email' ? 'a@example.com' : '8801712345678', 'status' => 'sent', 'sent_at' => now()]);
    }

    public function test_report_counts_each_channel_and_orders_from_links(): void
    {
        $this->message('email', ['delivered_at' => now(), 'opened_at' => now(), 'clicked_at' => now(), 'clicks' => 2]);
        $this->message('email', ['delivered_at' => now()]);
        $this->message('whatsapp', ['delivered_at' => now(), 'opened_at' => now()]);
        $this->message('sms', ['status' => 'failed', 'sent_at' => null, 'error' => 'No SIM']);
        $order = Order::create(['status' => 'pending', 'total' => 700, 'customer_email' => 'a@example.com',
            'attribution' => ['utm_source' => 'shebafile', 'utm_medium' => 'whatsapp', 'utm_campaign' => 'eid']]);
        $order->forceFill(['status' => 'completed', 'paid_at' => now()])->save();

        $all = ChannelReport::make(now()->subDay(), now())->totals();
        $this->assertSame(3, $all['sent']);
        $this->assertSame(3, $all['delivered']);
        $this->assertSame(2, $all['seen']);
        $this->assertSame(1, $all['failed']);

        $email = ChannelReport::make(now()->subDay(), now(), 'email')->totals();
        $this->assertSame(2, $email['sent']);
        $this->assertSame(50.0, $email['seen_rate']);
        $this->assertSame(2, $email['clicks']);

        $wa = ChannelReport::make(now()->subDay(), now(), 'whatsapp')->totals();
        $this->assertSame(1, $wa['orders']);
        $this->assertEquals(700, $wa['revenue']);
        $this->assertSame([['reason' => 'No SIM', 'total' => 1]], array_map(fn ($r) => ['reason' => $r['reason'], 'total' => (int) $r['total']], ChannelReport::make(now()->subDay(), now(), 'sms')->failures()));
    }

    public function test_text_links_are_shortened_and_clicks_counted(): void
    {
        $message = $this->message('sms');
        $body = Links::shortenTextLinks('Offer! '.url('/cart?utm_source=shebafile').'. Other: https://facebook.com/x', $message);
        $short = route('marketing.link', ['token' => $message->token, 'n' => 1]);
        $this->assertStringContainsString($short.'.', $body);
        $this->assertStringContainsString('https://facebook.com/x', $body);

        $this->get($short)->assertRedirect(url('/cart?utm_source=shebafile'));
        $message->refresh();
        $this->assertSame(1, $message->clicks);
        $this->assertNotNull($message->clicked_at);
        $this->get(route('marketing.link', ['token' => $message->token, 'n' => 5]))->assertRedirect(route('home'));
    }

    public function test_report_page_loads_with_channel_tabs_and_menu_names_are_clear(): void
    {
        $admin = $this->makeUser('admin');
        $admin->toggleEmailAuthentication(true);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel('admin');
        $this->message('whatsapp', ['delivered_at' => now(), 'opened_at' => now()]);

        Livewire::test(ChannelReportsPage::class)->assertOk()->call('pick', 'whatsapp')->assertSet('channel', 'whatsapp')
            ->assertSee('8801712345678');
        $this->assertSame('channels', ChannelReportsPage::getNavigationGroup());
        $this->assertStringNotContainsString('SMS & WhatsApp', SmsDeviceResource::getNavigationLabel());
    }
}
