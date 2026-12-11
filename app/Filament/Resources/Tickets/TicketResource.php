<?php

namespace App\Filament\Resources\Tickets;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Ticket;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

/** Customer support tickets: one conversation per problem, replies e-mailed to the customer. */
class TicketResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'support';

    protected static string $managePermission = 'reply';

    protected static ?string $model = Ticket::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static string|UnitEnum|null $navigationGroup = 'support';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('admin.tickets.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.tickets.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        // Counted at most once a minute: the menu is drawn on every admin page.
        $open = Cache::remember('nav.badge.ticket', 60, fn () => Ticket::query()->where('status', 'open')->count());

        return $open ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'open' => 'danger', 'answered' => 'success', 'on_hold' => 'warning', default => 'gray',
        };
    }

    public static function priorityColor(string $priority): string
    {
        return match ($priority) {
            'urgent' => 'danger', 'high' => 'warning', 'low' => 'gray', default => 'info',
        };
    }

    public static function options(string $key, array $values): array
    {
        return collect($values)->mapWithKeys(fn ($v) => [$v => __("admin.tickets.$key.$v")])->all();
    }

    public static function staffOptions(): array
    {
        return User::query()->permission(['support.reply'])->orWhereHas('roles', fn ($q) => $q->where('name', 'admin'))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Group::make()->columnSpan(['lg' => 2])->schema([
                Section::make(fn (Ticket $record) => $record->subject)->schema([
                    ViewEntry::make('conversation')->hiddenLabel()->view('filament.tickets.conversation')
                        ->state(fn (Ticket $record) => $record->messages()->with('user:id,name')->get()),
                ]),
            ]),
            Group::make()->columnSpan(['lg' => 1])->schema([
                Section::make()->columns(1)->schema([
                    TextEntry::make('status')->label(__('admin.common.status'))->badge()
                        ->formatStateUsing(fn ($state) => __('admin.tickets.statuses.'.$state))->color(fn ($state) => static::statusColor($state)),
                    TextEntry::make('priority')->label(__('Priority'))->badge()
                        ->formatStateUsing(fn ($state) => __('admin.tickets.priorities.'.$state))->color(fn ($state) => static::priorityColor($state)),
                    TextEntry::make('category')->label(__('Topic'))->formatStateUsing(fn ($state) => __('content.support.categories.'.$state)),
                    TextEntry::make('name')->label(__('Customer'))
                        ->formatStateUsing(fn (Ticket $record) => $record->name.' · '.$record->email)
                        ->url(fn (Ticket $record) => $record->user_id && auth('admin')->user()?->can('customers.view')
                            ? UserResource::getUrl('edit', ['record' => $record->user_id]) : null),
                    TextEntry::make('order.number')->label(__('Order'))->placeholder('—')
                        ->url(fn (Ticket $record) => $record->order_id && auth('admin')->user()?->can('orders.view')
                            ? OrderResource::getUrl('view', ['record' => $record->order_id]) : null),
                    TextEntry::make('product.name')->label(__('Product'))->getStateUsing(fn ($record, $component) => t(data_get($record, $component->getName())))->placeholder('—'),
                    TextEntry::make('assignee.name')->label(__('Assigned to'))->placeholder(__('Nobody yet')),
                    TextEntry::make('created_at')->label(__('admin.common.created'))->dateTime('d M Y, h:i A'),
                    TextEntry::make('locale')->label(__('Language'))->formatStateUsing(fn ($state) => config("shebafile.locales.$state.name") ?? $state),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('assignee:id,name'))
            ->columns([
                TextColumn::make('number')->label('#')->searchable()->color('gray'),
                TextColumn::make('subject')->label(__('Subject'))->weight('bold')->wrap()->searchable(['subject', 'email', 'name'])
                    ->description(fn (Ticket $record) => $record->name.' · '.$record->email),
                TextColumn::make('category')->label(__('Topic'))->formatStateUsing(fn ($state) => __('content.support.categories.'.$state))->toggleable(),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.tickets.statuses.'.$state))->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('priority')->label(__('Priority'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.tickets.priorities.'.$state))->color(fn ($state) => static::priorityColor($state)),
                TextColumn::make('assignee.name')->label(__('Assigned to'))->placeholder('—')->toggleable(),
                TextColumn::make('last_reply_at')->label(__('Last message'))->since()->sortable()
                    ->description(fn (Ticket $record) => $record->last_reply_by === 'staff' ? __('from us') : __('from customer')),
            ])
            ->filters([
                SelectFilter::make('status')->options(static::options('statuses', Ticket::STATUSES))->multiple()
                    ->default(['open', 'on_hold']),
                SelectFilter::make('priority')->options(static::options('priorities', Ticket::PRIORITIES)),
                SelectFilter::make('category')->label(__('Topic'))
                    ->options(collect(Ticket::CATEGORIES)->mapWithKeys(fn ($c) => [$c => __('content.support.categories.'.$c)])->all()),
                Filter::make('mine')->label(__('Assigned to me'))->query(fn (Builder $q) => $q->where('assigned_to', auth('admin')->id())),
            ])
            ->recordActions([ViewAction::make()->label(__('Open'))])
            ->recordUrl(fn (Ticket $record) => static::getUrl('view', ['record' => $record]))
            ->defaultSort('last_reply_at', 'desc');
    }

    public static function getRecordRouteKeyName(): ?string
    {
        return 'id';
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTickets::route('/'),
            'view' => Pages\ViewTicket::route('/{record}'),
        ];
    }
}
