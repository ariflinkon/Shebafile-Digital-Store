<?php

namespace App\Filament\Resources\EmailTemplates;

use App\Filament\Support\PlacedInNavigation;
use App\Models\EmailTemplate;
use App\Services\Mail\EmailTemplates;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

/** Wording of the store's own e-mails (delivery, tickets, gift cards …). */
class EmailTemplateResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = EmailTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope-open';

    protected static ?string $slug = 'email-templates';

    public static function getNavigationLabel(): string
    {
        return __('Order & account e-mails');
    }

    public static function getModelLabel(): string
    {
        return __('e-mail template');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Order & account e-mails');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('settings.manage');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit($record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete($record): bool
    {
        return static::canViewAny();
    }

    public static function options(): array
    {
        return collect(EmailTemplates::KEYS)->map(fn ($v) => __($v[0]))->all();
    }

    public static function form(Schema $schema): Schema
    {
        $lang = fn (string $locale) => [
            TextInput::make("subject.{$locale}")->label(__('Subject'))->maxLength(190),
            TextInput::make("greeting.{$locale}")->label(__('Greeting'))->maxLength(190),
            Textarea::make("intro.{$locale}")->label(__('Opening text'))->rows(4)
                ->helperText(__('Replaces the first paragraph. Leave a blank line between paragraphs.')),
            Textarea::make("outro.{$locale}")->label(__('Closing text'))->rows(3)->helperText(__('Added after the button.')),
        ];

        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('key')->label(__('E-mail'))->options(static::options())->required()->native(false)->live()
                    ->rule(fn ($record) => Rule::unique('email_templates', 'key')->ignore($record)),
                Toggle::make('is_active')->label(__('Use this wording'))->default(true)->inline(false),
                Text::make(fn ($get) => __('Placeholders you can use: :list. Empty fields keep the built-in text. File lists, license keys, links and buttons are always added by the site.', [
                    'list' => collect(EmailTemplates::KEYS[$get('key')][1] ?? ['name', 'site'])->map(fn ($p) => '{'.$p.'}')->join(', '),
                ]))->columnSpanFull(),
            ]),
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make('বাংলা')->schema($lang('bn')),
                Tab::make('English')->schema($lang('en')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->label(__('E-mail'))->formatStateUsing(fn ($state) => static::options()[$state] ?? $state),
                TextColumn::make('subject')->label(__('Subject'))->formatStateUsing(fn ($record) => t($record->subject))->limit(60),
                ToggleColumn::make('is_active')->label(__('In use')),
                TextColumn::make('updated_at')->label(__('Changed'))->since(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->label(__('Back to built-in'))]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageEmailTemplates::route('/')];
    }
}
