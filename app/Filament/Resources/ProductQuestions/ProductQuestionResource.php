<?php

namespace App\Filament\Resources\ProductQuestions;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Support\PlacedInNavigation;
use App\Models\ProductQuestion;
use App\Notifications\QuestionAnswered;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification as Toast;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use UnitEnum;

/** Pre-sale questions from product pages. Answering publishes it and e-mails the customer. */
class ProductQuestionResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'reviews';

    protected static string $managePermission = 'moderate';

    protected static ?string $model = ProductQuestion::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static string|UnitEnum|null $navigationGroup = 'catalog';

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('admin.reviews.question');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.reviews.questions');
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
        $open = Cache::remember('nav.badge.productquestion', 60, fn () => ProductQuestion::query()->whereNull('answer')->where('status', '!=', 'hidden')->count());

        return $open ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected static function canModerate(): bool
    {
        return (bool) auth('admin')->user()?->can('reviews.moderate');
    }

    /** Save the answer, publish it if asked, and e-mail the customer the first time it is answered. */
    public static function answer(ProductQuestion $question, string $answer, bool $publish = true, bool $notify = true): void
    {
        $first = blank($question->answer);
        $question->update([
            'answer' => trim($answer),
            'answered_by' => auth('admin')->id(),
            'answered_at' => now(),
            'status' => $publish ? 'published' : $question->status,
        ]);

        if ($first && $notify && $question->email) {
            Notification::route('mail', $question->email)->notify(new QuestionAnswered($question));
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('product:id,name,slug'))
            ->columns([
                TextColumn::make('product.name')->label(__('Product'))->getStateUsing(fn ($record, $column) => t(data_get($record, $column->getName())))->limit(40)->wrap(),
                TextColumn::make('question')->label(__('admin.reviews.question'))->wrap()->limit(200)->searchable(['question', 'answer'])
                    ->description(fn (ProductQuestion $record) => $record->answer ? '↳ '.str($record->answer)->limit(160) : null),
                TextColumn::make('email')->label(__('Customer'))->searchable(['email', 'name'])
                    ->description(fn (ProductQuestion $record) => $record->name),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.reviews.statuses.'.$state))
                    ->color(fn ($state) => ReviewResource::statusColor($state)),
                TextColumn::make('created_at')->label(__('Date'))->date('d M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(['pending', 'published', 'hidden'])->mapWithKeys(fn ($s) => [$s => __('admin.reviews.statuses.'.$s)])->all()),
                SelectFilter::make('answered')->label(__('Answered'))
                    ->options(['no' => __('Not answered yet'), 'yes' => __('Answered')])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'no' => $query->whereNull('answer'), 'yes' => $query->whereNotNull('answer'), default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('answer')->label(fn (ProductQuestion $record) => $record->answer ? __('Edit answer') : __('Answer'))
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')->color('primary')
                    ->visible(fn () => static::canModerate())
                    ->modalDescription(fn (ProductQuestion $record) => $record->question)
                    ->schema([
                        Textarea::make('answer')->label(__('Answer'))->required()->rows(5)->maxLength(3000),
                        Toggle::make('publish')->label(__('Show the question and answer on the product page'))->default(true),
                    ])
                    ->fillForm(fn (ProductQuestion $record) => ['answer' => $record->answer, 'publish' => $record->status !== 'hidden'])
                    ->action(function (ProductQuestion $record, array $data) {
                        $notify = blank($record->answer);
                        static::answer($record, $data['answer'], (bool) $data['publish']);
                        Toast::make()->title($notify ? __('Answered. The customer was e-mailed.') : __('Answer saved.'))->success()->send();
                    }),
                Action::make('hide')->label(__('Hide'))->icon('heroicon-o-eye-slash')->color('danger')
                    ->visible(fn (ProductQuestion $record) => $record->status !== 'hidden' && static::canModerate())
                    ->action(fn (ProductQuestion $record) => $record->update(['status' => 'hidden'])),
                Action::make('publish')->label(__('Publish'))->icon('heroicon-o-eye')->color('success')
                    ->visible(fn (ProductQuestion $record) => $record->status !== 'published' && filled($record->answer) && static::canModerate())
                    ->action(fn (ProductQuestion $record) => $record->update(['status' => 'published'])),
                DeleteAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageProductQuestions::route('/')];
    }
}
