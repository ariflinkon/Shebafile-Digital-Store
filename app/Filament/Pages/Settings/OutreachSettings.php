<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use App\Services\Outreach\WhatsappRunner;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Support\HtmlString;

/**
 * Own SMS / WhatsApp gateway (no third-party provider): SMS from your Android phone's SIM through the SMS app,
 * WhatsApp from your own number through the WhatsApp server on this hosting. Marketing only.
 */
class OutreachSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $slug = 'settings/sms-whatsapp';

    protected static ?int $navigationSort = 13;

    public static function group(): string
    {
        return 'sms';
    }

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('SMS & WhatsApp settings');
    }

    public function getTitle(): string
    {
        return __('SMS & WhatsApp');
    }

    protected function fields(): array
    {
        $senders = SmsDeviceResource::getUrl();

        return [
            Section::make(__('Channels'))->columns(2)
                ->description(__('No SMS or WhatsApp provider is used: messages go out from your own SIM and your own WhatsApp number. Marketing only (campaigns, abandoned cart, automations); orders are always delivered by e-mail.'))
                ->schema([
                    Toggle::make('enabled')->label(__('Send SMS from my Android phone'))
                        ->helperText(__('Install the SMS app on an Android phone with a SIM, then pair it in Marketing → Senders.')),
                    Toggle::make('whatsapp_enabled')->label(__('Send WhatsApp from my number'))
                        ->helperText(__('Add your WhatsApp number in Marketing → Senders and scan the QR with WhatsApp.')),
                    Text::make(new HtmlString('<a class="text-primary-600 underline" href="'.e($senders).'">'.e(__('Open Senders (phones and WhatsApp numbers) →')).'</a>'))->columnSpanFull(),
                ]),
            Section::make(__('Limits for new senders'))->columns(4)
                ->description(__('Operators and WhatsApp block numbers that send in bursts. Start low and raise slowly; each sender can be changed on its own page.'))
                ->schema([
                    TextInput::make('default_per_minute')->label(__('SMS per minute'))->numeric()->minValue(1)->maxValue(60),
                    TextInput::make('default_per_day')->label(__('SMS per day'))->numeric()->minValue(1),
                    TextInput::make('whatsapp_per_minute')->label(__('WhatsApp per minute'))->numeric()->minValue(1)->maxValue(30),
                    TextInput::make('whatsapp_per_day')->label(__('WhatsApp per day'))->numeric()->minValue(1),
                ]),
            Section::make(__('Opt-out'))->columns(2)->schema([
                TextInput::make('stop_keywords')->label(__('Opt-out words'))->helperText(__('Comma separated. A reply with one of these stops all marketing SMS and WhatsApp to that number.')),
                TextInput::make('start_keywords')->label(__('Opt-in words')),
                Textarea::make('marketing_footer.bn')->label(__('Line added to marketing messages (বাংলা)'))->rows(2),
                Textarea::make('marketing_footer.en')->label(__('Line added to marketing messages (English)'))->rows(2),
            ]),
            Section::make(__('Timing'))->columns(3)->collapsed()->schema([
                TextInput::make('poll_seconds')->label(__('Senders check for work every (seconds)'))->numeric()->minValue(5)->maxValue(600),
                TextInput::make('send_gap_ms')->label(__('Gap between messages (ms)'))->numeric()->minValue(500)->maxValue(120000),
                TextInput::make('max_attempts')->label(__('Tries per message'))->numeric()->minValue(1)->maxValue(10),
                TextInput::make('ttl_hours')->label(__('Drop a message not sent within (hours)'))->numeric()->minValue(1)->maxValue(720),
                TextInput::make('claim_timeout_minutes')->label(__('Re-queue if a sender does not report within (minutes)'))->numeric()->minValue(1)->maxValue(120),
                TextInput::make('pairing_minutes')->label(__('Pairing code valid for (minutes)'))->numeric()->minValue(1)->maxValue(120),
            ]),
            Section::make(__('WhatsApp server on this hosting'))->collapsed()
                ->description(__('Shared hosting cannot keep programs running by itself, so add this cron job once in hPanel → Advanced → Cron Jobs, every minute (* * * * *). It starts the WhatsApp server and restarts it if it stops. Needs Node.js 20+ (Hostinger has it).'))
                ->schema([
                    Text::make(new HtmlString('<code style="word-break:break-all">'.e(WhatsappRunner::cronCommand()).'</code>')),
                ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        foreach (['default_per_minute', 'default_per_day', 'whatsapp_per_minute', 'whatsapp_per_day', 'poll_seconds', 'send_gap_ms', 'max_attempts', 'ttl_hours', 'claim_timeout_minutes', 'pairing_minutes'] as $key) {
            if (isset($data[$key]) && $data[$key] !== '') {
                $data[$key] = (int) $data[$key];
            }
        }

        return $data;
    }
}
