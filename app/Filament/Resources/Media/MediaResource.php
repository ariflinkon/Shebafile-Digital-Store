<?php

namespace App\Filament\Resources\Media;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Filament\Support\PlacedInNavigation;
use App\Models\MediaItem;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Js;

/** WordPress-style media library for the public uploads disk (public/uploads). */
class MediaResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'content';

    protected static string $managePermission = 'manage';

    protected static ?string $model = MediaItem::class;

    protected static ?string $slug = 'media';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Media');
    }

    public static function getModelLabel(): string
    {
        return __('file');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Media');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Title'))->required()->maxLength(255),
            TextInput::make('alt')->label(__('Alt text (images)'))->maxLength(255),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        $grid = ($table->getLivewire()->mediaLayout ?? 'grid') === 'grid';
        $copy = fn () => Action::make('copyLink')->label(__('Copy link'))->icon('heroicon-o-link')->color('gray')
            ->alpineClickHandler(fn (MediaItem $record) => 'window.navigator.clipboard.writeText('.Js::from($record->url()).').then(() => new FilamentNotification().title('.Js::from(__('Link copied')).').success().send())');

        $columns = $grid
            ? [Stack::make([
                ViewColumn::make('preview')->view('filament.admin.media-preview'),
                TextColumn::make('name')->label(__('File'))->weight('semibold')->limit(30)->tooltip(fn (MediaItem $r) => $r->path)->searchable(['name', 'path'])
                    ->extraAttributes(['class' => 'sf-trunc']),
                TextColumn::make('meta')->state(fn (MediaItem $r) => static::meta($r))->color('gray')->size('sm'),
                TextColumn::make('created_at')->since()->color('gray')->size('xs'),
            ])->space(2)]
            : [
                ViewColumn::make('preview')->label('')->view('filament.admin.media-preview', ['small' => true]),
                TextColumn::make('name')->label(__('File'))->weight('semibold')->limit(50)->description(fn (MediaItem $r) => $r->path)->searchable(['name', 'path'])->sortable(),
                TextColumn::make('type')->label(__('Type'))->badge()->color('gray')->formatStateUsing(fn ($state, MediaItem $r) => strtoupper($r->extension ?: $state)),
                TextColumn::make('mime')->label(__('MIME'))->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('size')->label(__('Size'))->formatStateUsing(fn ($state, MediaItem $r) => $r->humanSize())->sortable(),
                TextColumn::make('width')->label(__('Dimensions'))->formatStateUsing(fn ($state, MediaItem $r) => $r->width ? $r->width.' × '.$r->height : '—'),
                TextColumn::make('created_at')->label(__('Uploaded'))->dateTime('d M Y, h:i A')->sortable(),
            ];

        return $table
            ->columns($columns)
            ->contentGrid($grid ? ['default' => 2, 'md' => 3, 'xl' => 4, '2xl' => 5] : null)
            ->paginated([20, 40, 80])
            ->defaultPaginationPageOption(40)
            ->recordActions([
                $copy()->iconButton()->tooltip(__('Copy link')),
                Action::make('open')->label(__('Open'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->iconButton()->tooltip(__('Open'))
                    ->url(fn (MediaItem $record) => $record->url(), shouldOpenInNewTab: true),
                RestoreAction::make()->iconButton()->tooltip(__('Restore')),
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make()->label(__('Move to trash'))->successNotificationTitle(__('Moved to trash'))
                        ->modalDescription(__('The file stays on the server until you delete it from the trash.')),
                    ForceDeleteAction::make()->label(__('Delete permanently'))
                        ->modalDescription(__('The file is removed from the server. Pages that use its link will show a broken image.')),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label(__('Move to trash'))->hidden(fn ($livewire) => $livewire->activeTab === 'trash'),
                    RestoreBulkAction::make()->visible(fn ($livewire) => $livewire->activeTab === 'trash'),
                    ForceDeleteBulkAction::make()->label(__('Delete permanently'))->visible(fn ($livewire) => $livewire->activeTab === 'trash'),
                ]),
            ])
            ->recordUrl(null)
            ->defaultSort('created_at', 'desc');
    }

    public static function meta(MediaItem $record): string
    {
        return collect([strtoupper((string) $record->extension), $record->humanSize(), $record->width ? $record->width.'×'.$record->height : null])
            ->filter()->join(' · ');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return ['index' => ListMedia::route('/')];
    }
}
