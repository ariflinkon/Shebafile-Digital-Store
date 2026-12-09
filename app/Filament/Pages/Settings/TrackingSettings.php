<?php

namespace App\Filament\Pages\Settings;

use App\Models\TrackingEvent;
use App\Services\Tracking\Tracker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Throwable;

/** Pixel IDs, server API tokens (encrypted), events on/off, consent mode, test button. */
class TrackingSettings extends SettingsPage
{
    public const EVENTS = ['PageView', 'ViewContent', 'ViewCategory', 'Search', 'AddToCart', 'AddToWishlist',
        'InitiateCheckout', 'AddPaymentInfo', 'Purchase', 'Lead', 'CompleteRegistration'];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $slug = 'settings/tracking';

    protected static ?int $navigationSort = 11;

    public static function group(): string
    {
        return 'tracking';
    }

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('tracking.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.tracking');
    }

    public function getTitle(): string
    {
        return __('admin.settings.tracking');
    }

    protected function fields(): array
    {
        return [
            Section::make('Facebook (Meta)')->columns(2)->collapsible()->schema([
                Toggle::make('fb_enabled')->label(__('admin.common.active'))->live()->columnSpanFull(),
                TextInput::make('fb_pixel_id')->label('Pixel ID')->maxLength(30)->required(fn (Get $get) => (bool) $get('fb_enabled')),
                TextInput::make('fb_access_token')->label(__('Conversions API access token'))->password()->revealable()
                    ->helperText(static::secretHint('fb_access_token')),
                TextInput::make('fb_test_event_code')->label(__('Test event code'))->maxLength(30)
                    ->helperText(__('Only while testing in Events Manager; clear it when live.')),
                TextInput::make('fb_graph_version')->label(__('Graph API version'))->maxLength(8)->regex('/^v\d+\.\d+$/'),
            ]),
            Section::make('Google')->columns(2)->collapsible()->schema([
                Toggle::make('ga4_enabled')->label('GA4')->live()->columnSpanFull(),
                TextInput::make('ga4_measurement_id')->label('Measurement ID (G-…)')->maxLength(30)->required(fn (Get $get) => (bool) $get('ga4_enabled')),
                TextInput::make('ga4_api_secret')->label(__('Measurement Protocol API secret'))->password()->revealable()
                    ->helperText(static::secretHint('ga4_api_secret')),
                TextInput::make('gads_id')->label('Google Ads ID (AW-…)')->maxLength(30),
                TextInput::make('gads_purchase_label')->label(__('Google Ads purchase conversion label'))->maxLength(60),
                TextInput::make('gtm_id')->label('Google Tag Manager (GTM-…)')->maxLength(30),
            ]),
            Section::make('TikTok')->columns(2)->collapsible()->schema([
                Toggle::make('tiktok_enabled')->label(__('admin.common.active'))->live()->columnSpanFull(),
                TextInput::make('tiktok_pixel_id')->label('Pixel ID')->maxLength(40)->required(fn (Get $get) => (bool) $get('tiktok_enabled')),
                TextInput::make('tiktok_access_token')->label(__('Events API access token'))->password()->revealable()
                    ->helperText(static::secretHint('tiktok_access_token')),
                TextInput::make('tiktok_test_event_code')->label(__('Test event code'))->maxLength(30),
            ]),
            Section::make('Pinterest')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('pinterest_enabled')->label(__('admin.common.active'))->live()->columnSpanFull(),
                TextInput::make('pinterest_tag_id')->label('Tag ID')->maxLength(30)->required(fn (Get $get) => (bool) $get('pinterest_enabled')),
                TextInput::make('pinterest_ad_account_id')->label(__('Ad account ID (for the Conversions API)'))->maxLength(30),
                TextInput::make('pinterest_access_token')->label(__('Conversions API access token'))->password()->revealable()
                    ->helperText(static::secretHint('pinterest_access_token')),
                Toggle::make('pinterest_test_mode')->label(__('Test mode (events are checked, not counted)')),
            ]),
            Section::make('Snapchat')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('snapchat_enabled')->label(__('admin.common.active'))->live()->columnSpanFull(),
                TextInput::make('snapchat_pixel_id')->label('Pixel ID')->maxLength(60)->required(fn (Get $get) => (bool) $get('snapchat_enabled')),
                TextInput::make('snapchat_access_token')->label(__('Conversions API access token'))->password()->revealable()
                    ->helperText(static::secretHint('snapchat_access_token')),
            ]),
            Section::make(__('Other'))->columns(2)->collapsible()->collapsed()->schema([
                TextInput::make('clarity_id')->label('Microsoft Clarity ID')->maxLength(30),
                TextInput::make('hotjar_id')->label('Hotjar Site ID')->numeric(),
            ]),
            Section::make(__('Events & privacy'))->columns(2)->schema([
                CheckboxList::make('events')->label(__('Events to send'))->options(array_combine(self::EVENTS, self::EVENTS))
                    ->columns(3)->columnSpanFull(),
                Toggle::make('consent_required')->label(__('Ask for cookie consent first (Consent Mode v2)'))
                    ->helperText(__('Needed for visitors from the EU/UK. When on, pixels wait until the visitor accepts the banner.')),
                Toggle::make('debug_log')->label(__('Keep a log of server events (14 days)')),
                Text::make(fn () => __('Purchase is sent once, when EPS confirms the payment. Product feeds: :fb and :google', [
                    'fb' => route('feeds.products', 'facebook'), 'google' => route('feeds.products', 'google'),
                ]))->columnSpanFull(),
            ]),
        ];
    }

    protected function formActions(): array
    {
        return [
            ...parent::formActions(),
            Action::make('sendTest')->label(__('Send a test event'))->color('gray')
                ->action(function () {
                    $tracker = app(Tracker::class);
                    $results = [];
                    foreach ($tracker->platforms() as $name => $platform) {
                        if (! $platform->serverReady()) {
                            continue;
                        }
                        try {
                            $eventId = 'test-'.now()->timestamp;
                            [$payload, $response] = $platform->send('AddToCart', [
                                'value' => 100, 'currency' => 'BDT', 'items' => [['id' => 'TEST', 'name' => 'Test product', 'price' => 100, 'quantity' => 1]],
                            ], $eventId, ['ip' => request()->ip(), 'user_agent' => (string) request()->userAgent(), 'url' => url('/'), 'external_id' => 'test']);
                            TrackingEvent::create(['platform' => $name, 'event' => 'AddToCart', 'event_id' => $eventId,
                                'status' => $response->successful() ? 'sent' : 'failed', 'http_status' => $response->status(),
                                'payload' => $payload, 'response' => $response->json() ?? ['body' => mb_substr($response->body(), 0, 500)]]);
                            $results[] = $name.': '.($response->successful() ? 'OK' : 'HTTP '.$response->status());
                        } catch (Throwable $e) {
                            $results[] = $name.': '.$e->getMessage();
                        }
                    }
                    Notification::make()->title($results ? __('Test sent') : __('No server-side API is set up yet.'))
                        ->body(implode("\n", $results))->persistent()->send();
                }),
        ];
    }
}
