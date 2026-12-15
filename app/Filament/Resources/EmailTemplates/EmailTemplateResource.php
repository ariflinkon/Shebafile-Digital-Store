<?php

namespace App\Filament\Resources\EmailTemplates;

use App\Filament\Support\PlacedInNavigation;
use App\Models\EmailTemplate;
use App\Services\Mail\BrandedMail;
use App\Services\Mail\EmailHtml;
use App\Services\Mail\EmailTemplates;
use App\Services\Mail\EmailTemplateTransfer;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Throwable;

/** The store's own e-mails (delivery, cancelled, failed, tickets …): changed wording or a whole custom HTML body. */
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
            Grid::make(['default' => 1, 'xl' => 2])->schema([
                Group::make([
                    TextInput::make("subject.{$locale}")->label(__('Subject'))->maxLength(190)->live(debounce: 700),
                    TextInput::make("preheader.{$locale}")->label(__('Preheader'))->maxLength(190)->live(debounce: 700)
                        ->helperText(__('The grey line shown after the subject in the inbox list.')),
                    Group::make([
                        TextInput::make("greeting.{$locale}")->label(__('Greeting'))->maxLength(190)->live(debounce: 700),
                        Textarea::make("intro.{$locale}")->label(__('Opening text'))->rows(4)->live(debounce: 700)
                            ->helperText(__('Replaces the first paragraph. Leave a blank line between paragraphs.')),
                        Textarea::make("outro.{$locale}")->label(__('Closing text'))->rows(3)->live(debounce: 700)->helperText(__('Added at the end.')),
                    ])->visible(fn (Get $get) => ! $get('html_mode')),
                    Textarea::make("html.{$locale}")->label(__('HTML body'))->rows(24)->live(debounce: 900)
                        ->extraInputAttributes(['style' => 'font-family:Consolas,Menlo,monospace;font-size:12.5px;line-height:1.5', 'spellcheck' => 'false'])
                        ->helperText(__('A fragment goes inside the branded header and footer; a full document (<html>) is sent as it is. <style> rules and the sf- classes are inlined on save; scripts, iframes and on* attributes are removed.'))
                        ->visible(fn (Get $get) => (bool) $get('html_mode')),
                ]),
                Html::make(fn (Get $get) => static::preview($get, $locale)),
            ]),
        ];

        return $schema->components([
            Section::make()->columnSpanFull()->columns(['default' => 1, 'sm' => 2, 'xl' => 4])->schema([
                Select::make('key')->label(__('E-mail'))->options(static::options())->required()->native(false)->live()->columnSpan(['default' => 1, 'sm' => 2, 'xl' => 1])
                    ->rule(fn ($record) => Rule::unique('email_templates', 'key')->ignore($record)),
                Select::make('style')->label(__('Layout style'))->options(BrandedMail::styleOptions())->native(false)->live()
                    ->placeholder(fn () => __('Store default (:style)', ['style' => BrandedMail::styleOptions()[BrandedMail::style()]])),
                Select::make('align')->label(__('Text and buttons'))->options(BrandedMail::alignOptions())->native(false)->live()
                    ->placeholder(fn () => __('Store default (:style)', ['style' => BrandedMail::alignOptions()[BrandedMail::align()]])),
                Select::make('theme')->label(__('Version'))->options(BrandedMail::themeOptions())->native(false)->live()
                    ->placeholder(fn () => __('Store default (:style)', ['style' => BrandedMail::themeOptions()[BrandedMail::theme()]])),
                Toggle::make('html_mode')->label(__('Custom HTML'))->inline(false)->live()
                    ->helperText(__('Off: change the wording of the built-in e-mail. On: write the whole body in HTML.')),
                Toggle::make('is_active')->label(__('Use this template'))->default(true)->inline(false),
                Text::make(fn (Get $get) => __('Placeholders: :list.', [
                    'list' => collect(EmailTemplates::placeholders($get('key')))->map(fn ($p) => '{'.$p.'}')->join(', '),
                ]))->columnSpanFull(),
                Text::make(fn () => __('Reusable classes: :list. Example: <a class="sf-btn" href="{downloads_url}">Open my downloads</a>', [
                    'list' => implode(', ', array_keys(EmailHtml::CLASSES)),
                ]))->columnSpanFull()->visible(fn (Get $get) => (bool) $get('html_mode')),
            ]),
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make('বাংলা')->schema($lang('bn')),
                Tab::make('English')->schema($lang('en')),
            ]),
        ]);
    }

    /** Live preview with sample data, in a sandboxed frame (no scripts), plus the size Gmail sees. */
    public static function preview(callable $get, string $locale): HtmlString
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            [$text, $blocks] = EmailTemplates::sampleVariables();
            $fill = fn (?string $value) => trim(strtr((string) $value, collect($text)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => $v])->all()));
            $subject = $fill($get("subject.{$locale}")) ?: __('Subject');
            $preheader = $fill($get("preheader.{$locale}")) ?: null;

            if ($get('html_mode')) {
                $compiled = EmailHtml::compile((string) $get("html.{$locale}"));
                $body = EmailHtml::fill($compiled, $text, $blocks);
                $html = $compiled === '' ? BrandedMail::wrap('<p style="color:#5E5679">'.e(__('Write or paste HTML to see it here.')).'</p>', null, $subject, $get('style'), $get('align'), $get('theme'))
                    : (EmailHtml::isDocument($body) ? $body : BrandedMail::wrap($body, $preheader, $subject, $get('style'), $get('align'), $get('theme')));
                $size = EmailHtml::bytes($html);
            } else {
                $mail = (new MailMessage)->subject($subject)->greeting($fill($get("greeting.{$locale}")) ?: __('delivery.mail.greeting', ['name' => $text['name']]));
                $intro = $fill($get("intro.{$locale}"));
                foreach ($intro !== '' ? preg_split("/\R{2,}/", $intro) : [__('The built-in first paragraph.')] as $p) {
                    $mail->line($p);
                }
                $mail->line(new HtmlString('<p style="margin:0 0 14px;font-size:13px;color:#5E5679">'.e(__('[Files, buttons and links are added here by the site.]')).'</p>'));
                foreach (array_filter(preg_split("/\R{2,}/", $fill($get("outro.{$locale}")))) as $p) {
                    $mail->line($p);
                }
                $mail->viewData['preheader'] = $preheader;
                $mail->viewData['style'] = $get('style');
                $mail->viewData['align'] = $get('align');
                $mail->viewData['theme'] = $get('theme');
                $html = BrandedMail::render($mail);
                $size = EmailHtml::bytes($html);
            }
        } catch (Throwable $e) {
            $html = '<p style="font-family:sans-serif;color:#D3263F">'.e($e->getMessage()).'</p>';
            $size = 0;
        } finally {
            app()->setLocale($previous);
        }

        $badge = static::sizeBadge($size);

        return new HtmlString('<div style="display:flex;justify-content:space-between;align-items:center;margin:0 0 6px;font-size:13px;font-weight:600">'
            .'<span>'.e(__('Preview (sample data)')).'</span>'.$badge.'</div>'
            .'<iframe sandbox title="'.e(__('Preview')).'" srcdoc="'.e($html).'" style="width:100%;height:760px;border:1px solid #E3DFEE;border-radius:4px;background:#F6F3FB"></iframe>');
    }

    public static function sizeBadge(int $bytes): string
    {
        [$bg, $fg, $note] = match (true) {
            $bytes > EmailHtml::WARN_BYTES => ['#FDF0F2', '#B0182F', ' · '.__('over 90 KB: Gmail may clip it')],
            $bytes > 40 * 1024 => ['#FFF6E5', '#8A5300', ''],
            default => ['#EEF8F2', '#13804A', ''],
        };

        return '<span style="display:inline-block;padding:2px 8px;border-radius:4px;background:'.$bg.';color:'.$fg.';font-size:12px;font-weight:600">'.e(EmailHtml::humanSize($bytes).$note).'</span>';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->label(__('E-mail'))->formatStateUsing(fn ($state) => static::options()[$state] ?? $state)->searchable(),
                TextColumn::make('html_mode')->label(__('Mode'))->badge()
                    ->formatStateUsing(fn ($state) => $state ? __('Custom HTML') : __('Wording'))->color(fn ($state) => $state ? 'primary' : 'gray'),
                TextColumn::make('style')->label(__('Layout'))->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => BrandedMail::styleOptions()[$state] ?? $state)->placeholder(__('Store default')),
                TextColumn::make('subject')->label(__('Subject'))->getStateUsing(fn ($record) => t($record->subject))->limit(60),
                TextColumn::make('size')->label(__('Size'))->badge()
                    ->formatStateUsing(fn ($state, EmailTemplate $record) => $record->html_mode && $state ? EmailHtml::humanSize((int) $state).((int) $state > EmailHtml::WARN_BYTES ? ' ⚠' : '') : '—')
                    ->color(fn ($state, EmailTemplate $record) => ! $record->html_mode ? 'gray' : ((int) $state > EmailHtml::WARN_BYTES ? 'danger' : ((int) $state > 40 * 1024 ? 'warning' : 'success')))
                    ->tooltip(fn ($state) => (int) $state > EmailHtml::WARN_BYTES ? __('Over 90 KB: Gmail clips e-mails at about 102 KB. Remove unused HTML or images.') : null),
                ToggleColumn::make('is_active')->label(__('In use')),
                TextColumn::make('updated_at')->label(__('Changed'))->since(),
            ])
            ->recordActions([EditAction::make()->modalWidth('7xl'), DeleteAction::make()->label(__('Back to built-in'))])
            ->toolbarActions([
                BulkAction::make('export')->label(__('Export JSON'))->icon('heroicon-o-arrow-down-tray')
                    ->action(fn (Collection $records) => response()->streamDownload(
                        fn () => print (app(EmailTemplateTransfer::class)->export($records)),
                        'shebafile-email-templates-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json'])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageEmailTemplates::route('/')];
    }
}
