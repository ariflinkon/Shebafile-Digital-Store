<?php

namespace App\Filament\Resources\Popups;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Coupon;
use App\Models\Popup;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Popups, slide-ins and the top announcement bar: offers, coupons, newsletter sign-up, exit intent. */
class PopupResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'marketing';

    protected static ?string $model = Popup::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-window';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('popup');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Popups & bars');
    }

    protected static function options(array $map): array
    {
        return collect($map)->map(fn ($label) => __($label))->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make(__('Content'))->columnSpan(['lg' => 2])->columns(2)->schema([
                TextInput::make('name')->label(__('Name (only you see it)'))->required()->maxLength(120)->columnSpanFull(),
                Radio::make('kind')->label(__('Type'))->options(static::options(Popup::KINDS))->default('modal')->required()->live()->inline()->columnSpanFull(),
                TextInput::make('title.bn')->label(__('Heading (বাংলা)'))->maxLength(150)->requiredWithout('title.en'),
                TextInput::make('title.en')->label(__('Heading (English)'))->maxLength(150),
                Textarea::make('body.bn')->label(__('Text (বাংলা)'))->rows(3)->maxLength(1000),
                Textarea::make('body.en')->label(__('Text (English)'))->rows(3)->maxLength(1000),
                FileUpload::make('image')->label(__('Image'))->image()->disk('uploads')->directory('popups')->maxSize(2048)
                    ->visible(fn (Get $get) => $get('kind') !== 'bar'),
                Select::make('coupon_id')->label(__('Show a coupon code'))->searchable()->preload()
                    ->options(fn () => Coupon::query()->where('is_active', true)->latest('id')->limit(100)->pluck('code', 'id')->map(fn ($c) => strtoupper($c))->all())
                    ->helperText(__('The popup hides itself when the coupon ends or is switched off.')),
                TextInput::make('button_label.bn')->label(__('Button text (বাংলা)'))->maxLength(60),
                TextInput::make('button_label.en')->label(__('Button text (English)'))->maxLength(60),
                TextInput::make('button_url')->label(__('Button link'))->maxLength(500)->placeholder('/shop or https://…'),
                Toggle::make('collect_email')->label(__('E-mail sign-up form (newsletter, with consent)'))->inline(false)
                    ->visible(fn (Get $get) => $get('kind') !== 'bar'),
            ]),
            Section::make(__('When and where'))->columnSpan(['lg' => 1])->schema([
                Toggle::make('is_active')->label(__('admin.common.active')),
                Select::make('trigger')->label(__('Show'))->options(static::options(Popup::TRIGGERS))->default('delay')->required()->native(false)->live()
                    ->visible(fn (Get $get) => $get('kind') !== 'bar'),
                TextInput::make('trigger_value')->numeric()->integer()->minValue(0)->maxValue(600)->default(5)
                    ->label(fn (Get $get) => $get('trigger') === 'scroll' ? __('After scrolling (%)') : __('After (seconds)'))
                    ->visible(fn (Get $get) => $get('kind') !== 'bar' && in_array($get('trigger'), ['delay', 'scroll'], true)),
                Select::make('pages')->label(__('Pages'))->multiple()->native(false)->options(static::options(Popup::PAGES))->default(['all'])
                    ->helperText(__('"Every page" never includes checkout.')),
                TagsInput::make('exclude_paths')->label(__('Never on these paths'))->placeholder('/blog/*'),
                Select::make('audience')->label(__('Who'))->options(static::options(Popup::AUDIENCES))->default('all')->native(false)->required(),
                Select::make('devices')->label(__('Devices'))->options(['all' => __('All'), 'mobile' => __('Mobile'), 'desktop' => __('Desktop')])->default('all')->native(false)->required(),
                TextInput::make('frequency_days')->label(__('Show again after (days)'))->numeric()->integer()->minValue(0)->maxValue(365)->default(7)
                    ->helperText(__('0 = every visit. Closing it or signing up counts.')),
                TextInput::make('priority')->label(__('Priority'))->numeric()->integer()->default(0)->helperText(__('Higher wins when two fit the same page.')),
                DateTimePicker::make('starts_at')->label(__('Starts'))->native(false)->seconds(false),
                DateTimePicker::make('ends_at')->label(__('Ends'))->native(false)->seconds(false)->after('starts_at'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $rate = fn (int $part, int $views) => $views ? round($part / $views * 100, 1).'%' : '–';

        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->weight('medium')
                    ->description(fn (Popup $record) => __(Popup::KINDS[$record->kind] ?? $record->kind).($record->kind !== 'bar' ? ' · '.__(Popup::TRIGGERS[$record->trigger] ?? $record->trigger) : '')),
                ToggleColumn::make('is_active')->label(__('admin.common.active')),
                TextColumn::make('views')->label(__('Views'))->numeric()->sortable(),
                TextColumn::make('clicks')->label(__('Clicks'))->numeric()->description(fn (Popup $record) => $rate($record->clicks, $record->views)),
                TextColumn::make('signups')->label(__('Sign-ups'))->numeric()->description(fn (Popup $record) => $rate($record->signups, $record->views)),
                TextColumn::make('ends_at')->label(__('Ends'))->dateTime('d M Y')->placeholder('—'),
            ])
            ->recordActions([EditAction::make(), ReplicateAction::make()->excludeAttributes(['views', 'clicks', 'signups'])
                ->beforeReplicaSaved(fn (Popup $replica) => $replica->fill(['is_active' => false, 'name' => $replica->name.' (copy)'])), DeleteAction::make()])
            ->defaultSort('priority', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPopups::route('/'),
            'create' => Pages\CreatePopup::route('/create'),
            'edit' => Pages\EditPopup::route('/{record}/edit'),
        ];
    }
}
