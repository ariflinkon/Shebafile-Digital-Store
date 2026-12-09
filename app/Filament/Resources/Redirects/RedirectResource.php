<?php

namespace App\Filament\Resources\Redirects;

use App\Filament\Support\PlacedInNavigation;
use App\Models\Redirect;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** 301 / 302 redirects: old WooCommerce links, renamed products, campaign short links. */
class RedirectResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = Redirect::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-right';

    protected static string|UnitEnum|null $navigationGroup = 'content';

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('admin.seo.redirect');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.seo.redirects');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('seo.manage');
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
        return $schema->columns(2)->components([
            TextInput::make('from_path')->label(__('Old address'))->required()->maxLength(500)->placeholder('/product/old-name')
                ->helperText(__('Path only; the domain and ?query are ignored.'))
                ->rule(fn (?Redirect $record) => function ($attribute, $value, $fail) use ($record) {
                    $exists = Redirect::query()->where('from_path', Redirect::normalize($value))
                        ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists();
                    if ($exists) {
                        $fail(__('This old address already has a redirect.'));
                    }
                }),
            TextInput::make('to_url')->label(__('New address'))->required()->maxLength(500)->placeholder('/product/new-name')
                ->rule(fn () => fn ($attribute, $value, $fail) => preg_match('~^(/|https?://)~i', (string) $value) ? null : $fail(__('Start with / or https://'))),
            Radio::make('status_code')->label(__('Type'))->inline()->default(301)
                ->options([301 => __('301 permanent'), 302 => __('302 temporary')]),
            Toggle::make('is_active')->label(__('admin.common.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('from_path')->label(__('Old address'))->searchable()->limit(60)->tooltip(fn (Redirect $record) => $record->from_path),
                TextColumn::make('to_url')->label(__('New address'))->searchable()->limit(60),
                TextColumn::make('status_code')->label(__('Type'))->badge()->color('gray'),
                TextColumn::make('hits')->label(__('Used'))->numeric()->sortable()
                    ->description(fn (Redirect $record) => $record->last_hit_at?->diffForHumans()),
                TextColumn::make('source')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                ToggleColumn::make('is_active')->label(__('admin.common.active')),
            ])
            ->filters([SelectFilter::make('source')->options(['admin' => 'admin', 'auto' => 'auto', 'import' => 'import'])])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRedirects::route('/')];
    }
}
