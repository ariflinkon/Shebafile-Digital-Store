<?php

namespace App\Filament\Resources\SmsDevices;

use App\Filament\Support\PlacedInNavigation;
use App\Models\SmsDevice;
use App\Services\Outreach\SmsGateway;
use App\Services\Outreach\WhatsappRunner;
use App\Support\Qr;
use BackedEnum;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

/**
 * Senders: the SMS phones (Android SMS app with your SIM) and WhatsApp numbers in one list, with tabs.
 * Both use the same table and API (docs/sms-gateway-api.md); each row's channel decides what it shows.
 * The QR type stays "geckox-sms" so the owner's existing GeckoX app pairs with this site too.
 */
class SmsDeviceResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = SmsDevice::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'sender';

    public static function getNavigationLabel(): string
    {
        return __('Sending phones & servers');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Sending phones & servers');
    }

    protected static ?string $slug = 'senders';

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.manage');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $wa = fn (Get $get) => $get('channel') === 'whatsapp';

        return $schema->components([
            ToggleButtons::make('channel')->label('What is it?')->inline()->required()->live()
                ->options(['whatsapp' => 'WhatsApp number', 'sms' => 'SMS phone (Android app)'])
                ->icons(['whatsapp' => 'heroicon-o-chat-bubble-left-right', 'sms' => 'heroicon-o-device-phone-mobile'])
                ->default(fn () => request()->query('tab') === 'sms' ? 'sms' : 'whatsapp')
                ->disabledOn('edit')
                ->afterStateUpdated(function (?string $state, callable $set) {
                    $isWa = $state === 'whatsapp';
                    $set('per_minute', (int) setting($isWa ? 'sms.whatsapp_per_minute' : 'sms.default_per_minute', $isWa ? 3 : 6));
                    $set('per_day', (int) setting($isWa ? 'sms.whatsapp_per_day' : 'sms.default_per_day', $isWa ? 100 : 200));
                }),
            Toggle::make('runs_here')->label('Run it on this website\'s hosting (built in)')->default(true)->visible($wa)
                ->helperText('Recommended. The website runs its own WhatsApp server. After saving, press "Link WhatsApp" and scan the QR with WhatsApp on your phone. Switch off only if you run your own server through the API.'),
            Grid::make(2)->schema([
                TextInput::make('name')->required()->placeholder(fn (Get $get) => $wa($get) ? 'Office WhatsApp' : 'Office phone · GP SIM'),
                TextInput::make('phone_number')->label(fn (Get $get) => $wa($get) ? 'WhatsApp number (filled in after linking)' : 'SIM number (info)'),
            ]),
            Grid::make(4)->schema([
                TextInput::make('per_minute')->label('Messages per minute')->numeric()->minValue(1)->required()
                    ->default(fn () => (int) setting('sms.whatsapp_per_minute', 3)),
                TextInput::make('per_day')->label('Messages per day')->numeric()->minValue(1)->required()
                    ->default(fn () => (int) setting('sms.whatsapp_per_day', 100)),
                Toggle::make('allow_marketing')->label('Also send marketing')->default(true)->inline(false),
                Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()
                    ->description(fn (SmsDevice $d) => trim(($d->channel === 'whatsapp' ? 'WhatsApp' : 'SMS').' · '.($d->phone_number ?: ($d->operator ?: '')), ' ·')),
                TextColumn::make('state')->label('Status')->badge()
                    ->state(fn (SmsDevice $d) => $d->channel === 'whatsapp'
                        ? (SmsDevice::LINK_STATES[$d->linkState()] ?? 'Not linked')
                        : (! $d->isPaired() ? 'Not paired' : (! $d->is_active ? 'Off' : ($d->isOnline() ? 'Online' : 'Offline'))))
                    ->color(fn (string $state) => match ($state) {
                        'Online', 'Linked' => 'success', 'Waiting for scan', 'Waiting for code', 'Connecting' => 'warning',
                        'Offline', 'Problem', 'Needs Node.js', 'Needs setup', 'Stopped' => 'danger', default => 'gray'
                    })
                    ->description(fn (SmsDevice $d) => $d->channel === 'whatsapp' ? ($d->linkState() === 'connected' ? null : $d->link_error)
                        : ($d->last_seen_at ? 'seen '.$d->last_seen_at->diffForHumans() : null)),
                TextColumn::make('battery')->formatStateUsing(fn (SmsDevice $d) => $d->channel === 'sms' && $d->battery !== null ? $d->battery.'%'.($d->charging ? ' ⚡' : '') : '—')
                    ->color(fn (SmsDevice $d) => $d->battery !== null && $d->battery < 20 && ! $d->charging ? 'danger' : null)->toggleable(),
                TextColumn::make('today')->label('Sent today')->state(fn (SmsDevice $d) => $d->sentSince(now()->startOfDay()).' / '.$d->per_day),
                TextColumn::make('per_minute')->label('Per min'),
                IconColumn::make('allow_marketing')->label('Marketing')->boolean(),
            ])
            ->recordActions([
                self::linkAction(),
                self::unlinkAction(),
                self::pairAction()->visible(fn (SmsDevice $d) => $d->channel === 'sms' || ! $d->runs_here),
                Actions\EditAction::make(),
                Action::make('unpair')->label('Unpair')->icon('heroicon-o-link-slash')->color('danger')->requiresConfirmation()
                    ->modalDescription('It stops getting messages at once. Pair it again to use it.')
                    ->visible(fn (SmsDevice $d) => $d->isPaired() && ! $d->runs_here)
                    ->action(fn (SmsDevice $d) => $d->forceFill(['token_hash' => null])->save()),
            ])
            ->toolbarActions([Actions\DeleteBulkAction::make()])
            ->emptyStateHeading('No sender yet')
            ->emptyStateDescription('Add your WhatsApp number (press "Link WhatsApp" and scan the QR) or an Android phone with the SMS app (the GeckoX app works for this site too).');
    }

    public static function linkAction(): Action
    {
        return Action::make('link')->icon('heroicon-o-qr-code')->color('success')
            ->label(fn (SmsDevice $d) => $d->linkState() === 'connected' ? 'WhatsApp status' : 'Link WhatsApp')
            ->modalHeading('Link your WhatsApp number')->modalWidth('md')
            ->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->visible(fn (SmsDevice $d) => $d->channel === 'whatsapp' && ($d->runs_here || $d->isPaired()))
            ->mountUsing(function (SmsDevice $d) {
                $d->forceFill(['link_requested_at' => now()])->save();
                // Get its folder ready now, so the WhatsApp cron job can start it within a minute.
                if ($d->runs_here && $d->is_active) {
                    rescue(fn () => app(WhatsappRunner::class)->enable($d), report: false);
                }
            })
            ->modalContent(function (SmsDevice $d) {
                $d->refresh();
                if ($d->linkState() !== 'connected') {
                    $d->forceFill(['link_requested_at' => now()])->saveQuietly(); // keeps the server showing fresh QR codes while this is open
                }
                $svg = $d->linkState() === 'qr' && $d->link_qr ? Qr::svg($d->link_qr, 248) : null;

                return view('filament.sms.whatsapp-link', ['device' => $d, 'state' => $d->linkState(), 'svg' => $svg]);
            })
            ->extraModalFooterActions(fn (SmsDevice $d) => $d->linkState() === 'connected' ? [] : [
                Action::make('useCode')->label(fn () => $d->link_phone ? 'Use a QR instead' : 'Link with phone number instead')->link()
                    ->schema(fn () => $d->link_phone ? [] : [TextInput::make('phone')->label('Your WhatsApp number')->placeholder('01711-000000')->required()->tel()])
                    ->modalHeading('Link with a code')->modalSubmitActionLabel('Get code')
                    ->modalDescription('WhatsApp shows a box for an 8-character code. Type the code you see here.')
                    ->requiresConfirmation(fn () => (bool) $d->link_phone)
                    ->action(function (array $data) use ($d) {
                        $phone = $d->link_phone ? null : SmsGateway::normalize($data['phone'] ?? '');
                        $d->forceFill(['link_phone' => $phone, 'link_requested_at' => now(), 'link_command' => 'restart'])->save();
                    }),
            ]);
    }

    public static function unlinkAction(): Action
    {
        return Action::make('unlink')->label('Unlink WhatsApp')->icon('heroicon-o-link-slash')->color('danger')->requiresConfirmation()
            ->modalDescription('The server logs out of your WhatsApp number and stops sending. You can link it again any time.')
            ->visible(fn (SmsDevice $d) => $d->channel === 'whatsapp' && $d->linkState() === 'connected')
            ->action(fn (SmsDevice $d) => $d->forceFill(['link_command' => 'logout'])->save());
    }

    public static function pairAction(): Action
    {
        return Action::make('pair')->label(fn (SmsDevice $d) => $d->isPaired() ? 'Pair again' : 'Pair')->icon('heroicon-o-qr-code')
            ->modalHeading(fn (SmsDevice $d) => $d->channel === 'whatsapp' ? 'Pair this WhatsApp server' : 'Pair this phone')
            ->modalSubmitAction(false)->modalCancelActionLabel('Done')
            ->modalContent(function (SmsDevice $d) {
                // The modal can re-render; keep showing the same code until it expires.
                $key = 'sms-pair:'.$d->id;
                $code = $d->pairing_expires_at?->isFuture() ? Cache::get($key) : null;
                if (! $code) {
                    $code = $d->startPairing();
                    Cache::put($key, $code, $d->pairing_expires_at);
                }
                $payload = json_encode(['type' => $d->channel === 'whatsapp' ? 'geckox-whatsapp' : 'geckox-sms', 'v' => 1, 'server' => url('/'), 'code' => $code], JSON_UNESCAPED_SLASHES);
                $svg = Qr::svg($payload, 224);

                return view('filament.sms.pair', ['device' => $d, 'code' => $code, 'svg' => $svg, 'server' => url('/'), 'minutes' => (int) setting('sms.pairing_minutes', 15)]);
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSmsDevices::route('/'),
            'create' => Pages\CreateSmsDevice::route('/create'),
            'edit' => Pages\EditSmsDevice::route('/{record}/edit'),
        ];
    }
}
