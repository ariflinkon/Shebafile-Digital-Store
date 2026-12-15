<?php

namespace App\Filament\Resources\MessageTemplates;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\EmailTemplates\EmailTemplateResource;
use App\Filament\Support\PlacedInNavigation;
use App\Marketing\MarketingEmailHtml;
use App\Marketing\MarketingSender;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use App\Services\Mail\BrandedMail;
use App\Services\Mail\EmailHtml;
use App\Services\Mail\MailSetup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

/** E-mail / SMS / WhatsApp texts in Bangla and English with {variables}. */
class MessageTemplateResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'marketing';

    protected static ?string $model = MessageTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('admin.marketing.templates.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.marketing.templates.plural');
    }

    public static function channelOptions(): array
    {
        return collect(MessageTemplate::CHANNELS)->mapWithKeys(fn ($c) => [$c => __('admin.marketing.channels.'.$c)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $variables = collect(MessageTemplate::VARIABLES)->map(fn ($v) => '{'.$v.'}')->join(' ');
        $email = fn (Get $get) => $get('channel') === 'email';
        $html = fn (Get $get) => $get('channel') === 'email' && (bool) $get('html_mode');
        $code = ['style' => 'font-family:Consolas,Menlo,monospace;font-size:12.5px;line-height:1.5', 'spellcheck' => 'false'];

        $lang = fn (string $locale, string $label) => [
            Grid::make(['default' => 1, 'xl' => 2])->schema([
                Group::make([
                    TextInput::make("subject.{$locale}")->label(__('Subject'))->maxLength(190)->live(debounce: 700)
                        ->visible($email)->required(fn (Get $get) => $locale === 'bn' && $get('channel') === 'email'),
                    TextInput::make("preheader.{$locale}")->label(__('Preheader'))->maxLength(190)->live(debounce: 700)->visible($email)
                        ->helperText(__('The grey line shown after the subject in the inbox list.')),
                    Textarea::make("body.{$locale}")->label(__('Text').' ('.$label.')')->rows(10)->live(debounce: 700)
                        ->required($locale === 'bn')->visible(fn (Get $get) => ! $html($get))
                        ->helperText(fn (Get $get) => $get('channel') === 'email'
                            ? __('Markdown: **bold**, [link text](https://…), # heading. A line with only a link such as {cart_url} becomes a button.') : null),
                    Textarea::make("html.{$locale}")->label(__('HTML body').' ('.$label.')')->rows(22)->live(debounce: 900)
                        ->extraInputAttributes($code)->visible($html)->required(fn (Get $get) => $locale === 'bn' && $html($get))
                        ->helperText(__('A fragment goes inside the branded header and footer; a full document (<html>) is sent as it is. <style> rules and the sf- classes are inlined on save; scripts, iframes and on* attributes are removed.')),
                ])->columnSpan(fn (Get $get) => $get('channel') === 'email' ? 1 : 'full'),
                Html::make(fn (Get $get) => static::preview($get, $locale))->visible($email),
            ]),
        ];

        return $schema->columns(1)->components([
            Section::make()->columns(['default' => 1, 'md' => 2])->schema([
                TextInput::make('name')->label(__('admin.common.name'))->required()->maxLength(190),
                Radio::make('channel')->label(__('Channel'))->options(static::channelOptions())->inline()->required()->live()->default('email'),
            ]),
            Section::make(__('E-mail design'))->visible($email)->columns(['default' => 1, 'sm' => 2, 'xl' => 4])->schema([
                Select::make('style')->label(__('Layout style'))->options(BrandedMail::styleOptions())->native(false)->live()
                    ->placeholder(fn () => __('Store default (:style)', ['style' => BrandedMail::styleOptions()[BrandedMail::style()]])),
                Select::make('align')->label(__('Text and buttons'))->options(BrandedMail::alignOptions())->native(false)->live()
                    ->placeholder(fn () => __('Store default (:style)', ['style' => BrandedMail::alignOptions()[BrandedMail::align()]])),
                Select::make('theme')->label(__('Version'))->options(BrandedMail::themeOptions())->native(false)->live()
                    ->placeholder(fn () => __('Store default (:style)', ['style' => BrandedMail::themeOptions()[BrandedMail::theme()]])),
                Toggle::make('html_mode')->label(__('Custom HTML'))->inline(false)->live()
                    ->helperText(__('Off: Markdown text. On: write the whole body in HTML.')),
                Text::make(fn () => __('Reusable classes: :list. Example: <a class="sf-btn" href="{cart_url}">Finish my order</a>. HTML blocks: {login_box}.', [
                    'list' => implode(', ', array_keys(EmailHtml::CLASSES)),
                ]))->columnSpanFull()->visible($html),
            ]),
            Section::make(__('Message'))->schema([
                Tabs::make()->tabs([
                    Tab::make('বাংলা')->schema($lang('bn', 'বাংলা')),
                    Tab::make('English')->schema($lang('en', 'English')),
                ]),
                Text::make(fn (Get $get) => match ($get('channel')) {
                    'email' => __('Links to this site get UTM tags and click tracking; an unsubscribe link is added at the bottom.'),
                    'sms' => __('SMS (sent from your own phone\'s SIM): 1 Bangla SMS = 70 characters, 1 English SMS = 160. Keep it short and add a link.'),
                    default => __('WhatsApp (sent from your own linked number): plain text, *bold*, _italic_, new lines and links work. Keep it personal; mass messages to people who do not know you get numbers blocked.'),
                }),
                Text::make(__('Variables: :list', ['list' => $variables])),
            ]),
        ]);
    }

    /** Sample values for previews and test sends. */
    public static function sampleVariables(string $to = 'rahim@example.com'): array
    {
        return [
            'name' => 'Rahim Uddin', 'first_name' => 'Rahim', 'email' => $to, 'phone' => $to, 'site' => t(setting('general.site_name')),
            'site_url' => url('/'), 'coupon' => 'TEST10', 'product' => 'Sample product', 'product_url' => url('/'), 'order_number' => '10001',
            'order_total' => money(1500, 'BDT', false), 'pay_url' => url('/'), 'cart_url' => url('/cart'), 'downloads_url' => url('/'),
            'review_url' => url('/'), 'expires_on' => now()->addWeek()->translatedFormat('j F Y'), 'unsubscribe_url' => url('/'),
            'order_url' => url('/'), 'login_email' => $to, 'default_password' => 'Sheba123456', 'set_password_url' => url('/'),
        ];
    }

    /** Live preview of the e-mail with sample data (sandboxed frame, no scripts) and its size. */
    public static function preview(callable $get, string $locale): HtmlString
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            $template = new MessageTemplate([
                'channel' => 'email', 'style' => $get('style'), 'align' => $get('align'), 'theme' => $get('theme'),
                'html_mode' => (bool) $get('html_mode'), 'preheader' => [$locale => $get("preheader.{$locale}")],
                'body' => [$locale => $get("body.{$locale}")], 'html' => [$locale => $get("html.{$locale}")],
            ]);
            $vars = static::sampleVariables();
            $subject = MessageTemplate::fillVariables((string) $get("subject.{$locale}"), $vars) ?: __('Subject');
            $html = MarketingEmailHtml::render($template, $vars, $subject, null, $locale);
            $size = EmailHtml::bytes($html);
        } catch (Throwable $e) {
            $html = '<p style="font-family:sans-serif;color:#D3263F">'.e($e->getMessage()).'</p>';
            $size = 0;
        } finally {
            app()->setLocale($previous);
        }

        return new HtmlString('<div style="display:flex;justify-content:space-between;align-items:center;margin:0 0 6px;font-size:13px;font-weight:600">'
            .'<span>'.e(__('Preview (sample data)')).'</span>'.EmailTemplateResource::sizeBadge($size).'</div>'
            .'<iframe sandbox title="'.e(__('Preview')).'" srcdoc="'.e($html).'" style="width:100%;height:720px;border:1px solid #E3DFEE;border-radius:4px;background:#F6F3FB"></iframe>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))->searchable()->weight('bold')
                    ->description(fn (MessageTemplate $record) => Str::limit(t($record->subject) ?: t($record->body), 80)),
                TextColumn::make('channel')->label(__('Channel'))->badge()->formatStateUsing(fn ($state) => __('admin.marketing.channels.'.$state)),
                TextColumn::make('style')->label(__('Layout'))->badge()->color('gray')
                    ->getStateUsing(fn (MessageTemplate $record) => $record->channel === 'email' ? (BrandedMail::styleOptions()[$record->style ?: BrandedMail::style()] ?? $record->style) : null)
                    ->formatStateUsing(fn ($state, MessageTemplate $record) => ($record->html_mode ? 'HTML · ' : '').Str::before((string) $state, ':'))
                    ->placeholder('—')->toggleable(),
                TextColumn::make('updated_at')->label(__('Updated'))->since()->sortable(),
            ])
            ->filters([SelectFilter::make('channel')->label(__('Channel'))->options(static::channelOptions())])
            ->recordActions([
                Action::make('sendTest')->label(__('Send test'))->icon('heroicon-o-paper-airplane')->color('gray')
                    ->visible(fn () => (bool) auth('admin')->user()?->can('marketing.send'))
                    ->schema(fn (MessageTemplate $record) => [
                        TextInput::make('to')->label($record->channel === 'email' ? __('admin.common.email') : __('admin.common.phone'))->required()
                            ->email($record->channel === 'email'),
                    ])
                    ->action(fn (MessageTemplate $record, array $data) => static::sendTest($record, $data['to'])),
                EditAction::make()->modalWidth('7xl'),
                DeleteAction::make()->hidden(fn (MessageTemplate $record) => Campaign::query()->where('template_id', $record->id)->exists()
                    || Automation::query()->where('template_id', $record->id)->exists()),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    /** Sends the template once with sample values (nothing is logged). */
    public static function sendTest(MessageTemplate $template, string $to): void
    {
        $sender = app(MarketingSender::class);
        $channel = $sender->channel($template->channel);
        if (! $channel->available()) {
            Notification::make()->title(__('This channel is switched off or not set up (Channels → E-mail settings / SMS & WhatsApp settings).'))->warning()->send();

            return;
        }
        // Use the mail settings as saved right now (the mail manager may have been created before they changed).
        if ($template->channel === 'email') {
            MailSetup::refresh();
        }
        $vars = static::sampleVariables($to);
        $message = new MarketingMessage(['channel' => $template->channel, 'recipient' => $to]);
        $message->token = Str::random(32);
        try {
            $result = $channel->send($message, $template, $template->render($vars), $vars);
        } catch (Throwable $e) {
            report($e);
            $result = ['ok' => false, 'error' => $e->getMessage()];
        }
        $mailer = $template->channel === 'email' ? ' ('.__('mailer').': '.MailSetup::marketingMailer().')' : '';
        $result['ok']
            ? Notification::make()->title(__('Test sent.'))->body(trim($mailer))->success()->send()
            : Notification::make()->title(__('Sending failed').$mailer)->body(mb_substr((string) ($result['error'] ?? ''), 0, 600))->danger()->persistent()->send();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMessageTemplates::route('/')];
    }
}
