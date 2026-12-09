<?php

namespace App\Filament\Resources\SmsMessages;

use App\Filament\Support\PlacedInNavigation;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Services\Outreach\SmsGateway;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use UnitEnum;

/** Outbox: every SMS and WhatsApp message, waiting or sent, with why a waiting one has not gone out yet. */
class SmsMessageResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = SmsMessage::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 41;

    protected static ?string $slug = 'outbox';

    public static function getNavigationLabel(): string
    {
        return __('SMS & WhatsApp outbox');
    }

    public static function getModelLabel(): string
    {
        return __('message');
    }

    public static function getPluralModelLabel(): string
    {
        return __('SMS & WhatsApp outbox');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canManage(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.send');
    }

    public static function table(Table $table): Table
    {
        $senders = null;
        $sendersFor = function (string $channel) use (&$senders) {
            $senders ??= SmsDevice::query()->where('is_active', true)->whereNotNull('token_hash')->get(['channel', 'allow_marketing']);
            $c = $senders->where('channel', $channel);

            return ['any' => $c->isNotEmpty(), 'marketing' => $c->where('allow_marketing', true)->isNotEmpty()];
        };

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('device:id,name'))
            ->columns([
                TextColumn::make('to')->label(__('To'))->searchable()->formatStateUsing(fn (string $state) => '+'.$state)
                    ->description(fn (SmsMessage $m) => SmsGateway::CHANNELS[$m->channel].' · '.$m->purpose),
                TextColumn::make('body')->label(__('Message'))->searchable()->wrap()->limit(90)
                    ->tooltip(fn (SmsMessage $m) => Str::limit($m->body, 600)),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state, SmsMessage $m) => $m->read_at ? __('Seen') : ucfirst($state))
                    ->color(fn (string $state, SmsMessage $m) => $m->read_at ? 'info' : match ($state) {
                        'delivered', 'sent' => 'success', 'failed' => 'danger', 'cancelled' => 'gray', default => 'warning',
                    })
                    ->description(fn (SmsMessage $m) => $m->status === 'queued'
                        ? app(SmsGateway::class)->waitReason($m, $sendersFor($m->channel))
                        : ($m->error ? Str::limit($m->error, 80) : ($m->purchased_at ? __('Bought').' ✓' : null))),
                TextColumn::make('device.name')->label(__('Sender'))->placeholder('—')->toggleable(),
                TextColumn::make('attempts')->label(__('Tries'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label(__('Queued'))->since()->sortable()
                    ->description(fn (SmsMessage $m) => $m->sent_at ? __('sent').' '.$m->sent_at->diffForHumans() : null),
            ])
            ->filters([
                SelectFilter::make('channel')->label(__('Channel'))->options(SmsGateway::CHANNELS),
                SelectFilter::make('status')->label(__('Status'))->multiple()
                    ->options(collect(SmsMessage::STATUSES)->mapWithKeys(fn ($s) => [$s => ucfirst($s)])->all()),
                SelectFilter::make('purpose')->options(['marketing' => 'marketing', 'transactional' => 'transactional']),
                Filter::make('seen')->label(__('Seen (WhatsApp)'))->query(fn (Builder $query) => $query->whereNotNull('read_at')),
                Filter::make('bought')->label(__('Bought within 7 days'))->query(fn (Builder $query) => $query->whereNotNull('purchased_at')),
            ])
            ->recordActions([
                Action::make('sendNow')->label(__('Send now'))->icon('heroicon-o-bolt')->color('gray')
                    ->tooltip(__('Ignore quiet hours and the wait before the next try'))
                    ->visible(fn (SmsMessage $m) => static::canManage() && $m->status === 'queued')
                    ->action(fn (SmsMessage $m) => $m->update(['skip_quiet_hours' => true, 'send_after' => null])),
                Action::make('retry')->label(__('Try again'))->icon('heroicon-o-arrow-path')->color('gray')
                    ->visible(fn (SmsMessage $m) => static::canManage() && $m->status === 'failed')
                    ->action(fn (SmsMessage $m) => $m->update(['status' => 'queued', 'attempts' => 0, 'error' => null, 'sms_device_id' => null,
                        'send_after' => null, 'expires_at' => now()->addHours(max(1, (int) setting('sms.ttl_hours', 48)))])),
                Action::make('cancel')->label(__('Cancel'))->icon('heroicon-o-x-mark')->color('danger')->requiresConfirmation()
                    ->visible(fn (SmsMessage $m) => static::canManage() && $m->status === 'queued')
                    ->action(fn (SmsMessage $m) => $m->update(['status' => 'cancelled', 'error' => 'Cancelled in the admin'])),
            ])
            ->toolbarActions([
                BulkAction::make('cancelSelected')->label(__('Cancel waiting'))->icon('heroicon-o-x-mark')->color('danger')->requiresConfirmation()
                    ->visible(fn () => static::canManage())
                    ->action(fn (Collection $records) => SmsMessage::query()->whereKey($records->modelKeys())->where('status', 'queued')
                        ->update(['status' => 'cancelled', 'error' => 'Cancelled in the admin'])),
            ])
            ->defaultSort('id', 'desc')
            ->poll('30s')
            ->emptyStateHeading(__('No messages yet'))
            ->emptyStateDescription(__('Campaigns, automations (abandoned cart, unpaid order…) and "Send a message" put SMS and WhatsApp messages here; your phone and WhatsApp number send them.'));
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSmsMessages::route('/')];
    }
}
