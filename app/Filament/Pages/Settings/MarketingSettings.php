<?php

namespace App\Filament\Pages\Settings;

use App\Marketing\Channels\SmsChannel;
use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Throwable;

/** SMS gateway, WhatsApp Cloud API (both marketing only), sending speed, quiet hours, opt-in. */
class MarketingSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $slug = 'settings/marketing';

    protected static ?int $navigationSort = 12;

    public static function group(): string
    {
        return 'marketing';
    }

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.marketing');
    }

    public function getTitle(): string
    {
        return __('admin.settings.marketing');
    }

    protected function fields(): array
    {
        return [
            Section::make('SMS')->description(__('Marketing only: order delivery always goes by e-mail.'))
                ->columns(2)->collapsible()->schema([
                    Toggle::make('sms_enabled')->label(__('Send marketing SMS'))->live()->columnSpanFull(),
                    Select::make('sms_provider')->label(__('Provider'))->live()->native(false)
                        ->options(['bulksmsbd' => 'BulkSMSBD', 'smsnetbd' => 'sms.net.bd', 'custom' => __('Other (custom URL)')]),
                    Radio::make('sms_method')->label(__('HTTP method'))->inline()->options(['GET' => 'GET', 'POST' => 'POST']),
                    TextInput::make('sms_url')->label(__('Custom API URL'))->columnSpanFull()->maxLength(500)
                        ->visible(fn (Get $get) => $get('sms_provider') === 'custom')
                        ->required(fn (Get $get) => $get('sms_enabled') && $get('sms_provider') === 'custom')
                        ->helperText(__('Use {to}, {message}, {api_key} and {sender_id}; they are filled for every SMS.')),
                    TextInput::make('sms_api_key')->label(__('API key'))->password()->revealable()->helperText(static::secretHint('sms_api_key')),
                    TextInput::make('sms_sender_id')->label(__('Sender ID / masking'))->maxLength(30),
                    TextInput::make('sms_success_contains')->label(__('Success answer contains'))->maxLength(60)
                        ->helperText(__('Optional, e.g. 202 or SMS Submitted Successfully. Empty = any HTTP 200 counts as sent.')),
                ]),
            Section::make('WhatsApp')->description(__('WhatsApp Business Cloud API (Meta). Marketing messages must use a template approved in WhatsApp Manager.'))
                ->columns(2)->collapsible()->schema([
                    Toggle::make('whatsapp_enabled')->label(__('Send WhatsApp messages'))->live()->columnSpanFull(),
                    TextInput::make('whatsapp_phone_number_id')->label(__('Phone number ID'))->maxLength(40)
                        ->required(fn (Get $get) => (bool) $get('whatsapp_enabled')),
                    TextInput::make('whatsapp_token')->label(__('Access token (system user)'))->password()->revealable()
                        ->helperText(static::secretHint('whatsapp_token')),
                    TextInput::make('whatsapp_graph_version')->label(__('Graph API version'))->maxLength(8)->regex('/^v\d+\.\d+$/'),
                ]),
            Section::make(__('Sending'))->columns(2)->schema([
                TextInput::make('sends_per_minute')->label(__('Campaign messages per minute'))->numeric()->minValue(1)->maxValue(1000)
                    ->helperText(__('Hostinger allows a limited number of e-mails per hour; keep this modest.')),
                TextInput::make('utm_source')->label('utm_source')->maxLength(40),
                Select::make('quiet_start')->label(__('No SMS / WhatsApp from'))->options(self::hours())->native(false),
                Select::make('quiet_end')->label(__('until'))->options(self::hours())->native(false),
                TextInput::make('abandoned_after_minutes')->label(__('Checkout counts as abandoned after (minutes)'))->numeric()->minValue(10),
                Toggle::make('double_opt_in')->label(__('Newsletter sign-ups confirm by e-mail (double opt-in)')),
                Text::make(fn () => __('Newsletter form: POST :url with email (and name).', ['url' => route('newsletter.subscribe')]))->columnSpanFull(),
            ]),
        ];
    }

    protected static function hours(): array
    {
        return collect(range(0, 23))->mapWithKeys(fn ($h) => [$h => sprintf('%02d:00', $h)])->all();
    }

    protected function formActions(): array
    {
        return [
            ...parent::formActions(),
            Action::make('testSms')->label(__('Send test SMS'))->color('gray')
                ->schema([TextInput::make('phone')->label(__('Phone'))->required()->tel()->placeholder('01XXXXXXXXX')])
                ->action(function (array $data) {
                    $channel = app(SmsChannel::class);
                    if (! $channel->available()) {
                        Notification::make()->title(__('Save SMS settings and switch SMS on first.'))->warning()->send();

                        return;
                    }
                    $template = new MessageTemplate(['channel' => 'sms', 'body' => ['en' => 'Test']]);
                    $message = new MarketingMessage(['channel' => 'sms', 'recipient' => $data['phone']]);
                    try {
                        $result = $channel->send($message, $template, ['subject' => null, 'body' => t(setting('general.site_name')).': test SMS'], []);
                    } catch (Throwable $e) {
                        $result = ['ok' => false, 'error' => $e->getMessage()];
                    }
                    $result['ok']
                        ? Notification::make()->title(__('Test SMS sent.'))->success()->send()
                        : Notification::make()->title(__('SMS failed'))->body($result['error'] ?? '')->danger()->persistent()->send();
                }),
        ];
    }
}
