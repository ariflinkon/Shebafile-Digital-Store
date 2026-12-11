<?php

namespace App\Filament\Resources\Reviews;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Review;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

/** Customer reviews: approve before they show, reply in public, hide spam. */
class ReviewResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'reviews';

    protected static string $managePermission = 'moderate';

    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static string|UnitEnum|null $navigationGroup = 'catalog';

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('admin.reviews.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.reviews.plural');
    }

    /** Reviews come from customers only; staff never write them. */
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
        $pending = Cache::remember('nav.badge.review', 60, fn () => Review::query()->where('status', 'pending')->count());

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'approved', 'published' => 'success', 'pending' => 'warning', default => 'danger',
        };
    }

    protected static function canModerate(): bool
    {
        return (bool) auth('admin')->user()?->can('reviews.moderate');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['product:id,name,slug', 'user:id,name,email']))
            ->columns([
                TextColumn::make('product.name')->label(__('Product'))->getStateUsing(fn ($record, $column) => t(data_get($record, $column->getName())))->limit(40)->wrap(),
                TextColumn::make('rating')->label(__('Rating'))->sortable()
                    ->formatStateUsing(fn (int $state) => str_repeat('★', $state).str_repeat('☆', 5 - $state))->color('warning'),
                TextColumn::make('body')->label(__('Review'))->wrap()->limit(160)
                    ->description(fn (Review $record) => $record->title)->searchable(['title', 'body'])
                    ->placeholder('—'),
                TextColumn::make('user.email')->label(__('Customer'))->searchable()
                    ->description(fn (Review $record) => $record->displayName()),
                IconColumn::make('verified_purchase')->label(__('Bought it'))->boolean(),
                IconColumn::make('reply')->label(__('Replied'))->boolean()->state(fn (Review $record) => filled($record->reply)),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.reviews.statuses.'.$state))->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('created_at')->label(__('Date'))->date('d M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(Review::STATUSES)->mapWithKeys(fn ($s) => [$s => __('admin.reviews.statuses.'.$s)])->all()),
                SelectFilter::make('rating')->options([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★']),
                TernaryFilter::make('verified_purchase')->label(__('Bought it')),
            ])
            ->recordActions([
                Action::make('approve')->label(__('Approve'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Review $record) => $record->status !== 'approved' && static::canModerate())
                    ->action(fn (Review $record) => $record->update(['status' => 'approved'])),
                Action::make('reject')->label(__('Hide'))->icon('heroicon-o-eye-slash')->color('danger')
                    ->visible(fn (Review $record) => $record->status !== 'rejected' && static::canModerate())
                    ->action(fn (Review $record) => $record->update(['status' => 'rejected'])),
                Action::make('reply')->label(__('Reply'))->icon('heroicon-o-chat-bubble-left-right')->color('gray')
                    ->visible(fn () => static::canModerate())
                    ->schema([Textarea::make('reply')->label(__('Public reply'))->rows(4)->maxLength(2000)
                        ->helperText(__('Shown under the review on the product page. Leave empty to remove the reply.'))])
                    ->fillForm(fn (Review $record) => ['reply' => $record->reply])
                    ->action(fn (Review $record, array $data) => $record->update([
                        'reply' => filled($data['reply']) ? trim($data['reply']) : null,
                        'replied_at' => filled($data['reply']) ? now() : null,
                        'replied_by' => filled($data['reply']) ? auth('admin')->id() : null,
                    ])),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')->label(__('Approve'))->icon('heroicon-o-check')->color('success')
                        ->visible(fn () => static::canModerate())->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'approved'])),
                    BulkAction::make('reject')->label(__('Hide'))->icon('heroicon-o-eye-slash')->color('danger')
                        ->visible(fn () => static::canModerate())->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'rejected'])),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageReviews::route('/')];
    }
}
