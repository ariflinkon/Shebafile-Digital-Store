<?php

namespace App\Filament\Resources\Users;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use UnitEnum;

class UserResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'users';

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'people';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('admin.users.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.users.plural');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'phone'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label(__('admin.common.name'))->required()->maxLength(120),
                TextInput::make('email')->label(__('admin.common.email'))->email()->required()->maxLength(191)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn ($state) => strtolower(trim((string) $state))),
                TextInput::make('phone')->label(__('admin.common.phone'))->tel()->maxLength(32),
                Select::make('status')->label(__('admin.common.status'))->required()->native(false)
                    ->options([
                        User::STATUS_ACTIVE => __('admin.users.status_active'),
                        User::STATUS_SUSPENDED => __('admin.users.status_suspended'),
                    ])->default(User::STATUS_ACTIVE),
                TextInput::make('password')->label(__('admin.users.password'))->password()->revealable()
                    ->minLength(8)->maxLength(255)
                    ->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $operation) => $operation === 'create')
                    ->helperText(__('admin.users.password_hint')),
                DateTimePicker::make('email_verified_at')->label(__('admin.users.verified'))->native(false),
            ]),
            Section::make(__('admin.users.roles'))
                ->visible(fn () => auth('admin')->user()?->can('roles.manage'))
                ->schema([
                    CheckboxList::make('roles')->hiddenLabel()
                        ->relationship('roles', 'name')
                        ->getOptionLabelFromRecordUsing(fn (Role $record) => t(config("shebafile.roles.{$record->name}.label")) ?: $record->name)
                        // Only admins can hand out the admin role.
                        ->disableOptionWhen(fn (string $value) => ! auth('admin')->user()?->isAdmin()
                            && (string) Role::findByName('admin', 'web')->getKey() === $value)
                        ->columns(3),
                ]),
            Section::make(__('admin.users.marketing'))->columns(2)->collapsed()->schema([
                Toggle::make('email_marketing_consent')->label(__('account.profile.email_marketing')),
                Toggle::make('phone_marketing_consent')->label(__('account.profile.phone_marketing')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('roles')->withCount('orders'))
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))
                    ->description(fn (User $record) => $record->email)
                    ->searchable(['name', 'email', 'phone'])->sortable(),
                TextColumn::make('roles.name')->label(__('admin.users.roles'))->badge()
                    ->formatStateUsing(fn (string $state) => t(config("shebafile.roles.{$state}.label")) ?: $state)
                    ->color(fn (string $state) => match ($state) {
                        'admin' => 'danger', 'customer' => 'gray', default => 'primary'
                    }),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __('admin.users.status_'.$state))
                    ->color(fn (string $state) => $state === User::STATUS_ACTIVE ? 'success' : 'danger'),
                IconColumn::make('email_verified_at')->label(__('admin.users.verified'))->boolean()
                    ->getStateUsing(fn (User $record) => $record->email_verified_at !== null),
                IconColumn::make('two_factor')->label(__('admin.users.two_factor'))->boolean()
                    ->getStateUsing(fn (User $record) => filled($record->app_authentication_secret) || $record->has_email_authentication)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('orders_count')->label(__('admin.orders.plural'))->sortable()->toggleable(),
                TextColumn::make('source')->label(__('admin.users.source'))->badge()->color('gray')->toggleable(),
                TextColumn::make('last_login_at')->label(__('admin.users.last_login'))->since()->sortable()->toggleable(),
                TextColumn::make('created_at')->label(__('admin.common.created'))->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('roles')->label(__('admin.users.roles'))->relationship('roles', 'name')->multiple()->preload(),
                SelectFilter::make('status')->label(__('admin.common.status'))->options([
                    User::STATUS_ACTIVE => __('admin.users.status_active'),
                    User::STATUS_SUSPENDED => __('admin.users.status_suspended'),
                ]),
                TernaryFilter::make('email_verified_at')->label(__('admin.users.verified'))->nullable(),
                SelectFilter::make('source')->label(__('admin.users.source'))->options([
                    'register' => 'register', 'google' => 'google', 'facebook' => 'facebook',
                    'guest_checkout' => 'guest_checkout', 'admin' => 'admin', 'lead_magnet' => 'lead_magnet', 'newsletter' => 'newsletter', 'import' => 'import',
                ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('sendReset')->label(__('admin.users.send_reset'))->icon('heroicon-o-key')
                        ->requiresConfirmation()
                        ->action(function (User $record) {
                            Password::broker()->sendResetLink(['email' => $record->email]);
                            Notification::make()->title(__('admin.users.reset_sent'))->success()->send();
                        }),
                    Action::make('reset2fa')->label(__('admin.users.reset_2fa'))->icon('heroicon-o-shield-exclamation')
                        ->color('warning')->requiresConfirmation()
                        ->visible(fn (User $record) => filled($record->app_authentication_secret) || $record->has_email_authentication)
                        ->authorize(fn () => auth('admin')->user()?->isAdmin())
                        ->action(function (User $record) {
                            $record->forceFill([
                                'app_authentication_secret' => null,
                                'app_authentication_recovery_codes' => null,
                                'has_email_authentication' => false,
                            ])->save();
                            activity('security')->performedOn($record)->causedBy(auth('admin')->user())->log('two_factor_reset');
                            Notification::make()->title(__('admin.users.reset_2fa_done'))->success()->send();
                        }),
                    Action::make('toggleStatus')
                        ->label(fn (User $record) => $record->isActive() ? __('admin.users.suspend') : __('admin.users.activate'))
                        ->icon(fn (User $record) => $record->isActive() ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                        ->color(fn (User $record) => $record->isActive() ? 'danger' : 'success')
                        ->requiresConfirmation()
                        ->hidden(fn (User $record) => $record->is(auth('admin')->user()))
                        ->action(fn (User $record) => $record->update([
                            'status' => $record->isActive() ? User::STATUS_SUSPENDED : User::STATUS_ACTIVE,
                        ])),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('suspend')->label(__('admin.users.suspend'))->icon('heroicon-o-no-symbol')->color('danger')
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => $records
                            ->reject(fn (User $u) => $u->is(auth('admin')->user()))
                            ->each->update(['status' => User::STATUS_SUSPENDED])),
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make()->authorize(fn () => auth('admin')->user()?->isAdmin()),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function canEdit(Model $record): bool
    {
        // Only admins may change an admin account (no privilege escalation via password reset).
        return static::userCan('manage') && (! $record->isAdmin() || auth('admin')->user()?->isAdmin());
    }

    public static function canDelete(Model $record): bool
    {
        // Nobody deletes their own account from here.
        return static::canEdit($record) && ! $record->is(auth('admin')->user());
    }

    public static function getRelations(): array
    {
        return [RelationManagers\OrdersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
