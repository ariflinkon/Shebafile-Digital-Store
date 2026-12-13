<?php

namespace App\Filament\Resources\MessageTemplates;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Marketing\MarketingSender;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use App\Services\Mail\MailSetup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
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

        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('admin.common.name'))->required()->maxLength(190),
            Radio::make('channel')->label(__('Channel'))->options(static::channelOptions())->inline()->required()->live()->default('email'),
            Section::make(__('Message'))->columnSpanFull()->columns(2)->schema([
                TextInput::make('subject.bn')->label(__('Subject').' (বাংলা)')->maxLength(190)
                    ->visible(fn (Get $get) => $get('channel') === 'email')->required(fn (Get $get) => $get('channel') === 'email'),
                TextInput::make('subject.en')->label(__('Subject').' (English)')->maxLength(190)
                    ->visible(fn (Get $get) => $get('channel') === 'email'),
                Textarea::make('body.bn')->label(__('Text').' (বাংলা)')->rows(9)->required(),
                Textarea::make('body.en')->label(__('Text').' (English)')->rows(9),
                Text::make(fn (Get $get) => match ($get('channel')) {
                    'email' => __('E-mail text is Markdown: **bold**, [link text](https://…), # heading. Links to this site get UTM tags and click tracking.'),
                    'sms' => __('SMS (sent from your own phone\'s SIM): 1 Bangla SMS = 70 characters, 1 English SMS = 160. Keep it short and add a link.'),
                    default => __('WhatsApp (sent from your own linked number): plain text, *bold*, _italic_, new lines and links work. Keep it personal; mass messages to people who do not know you get numbers blocked.'),
                })->columnSpanFull(),
                Text::make(__('Variables: :list', ['list' => $variables]))->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))->searchable()->weight('bold')
                    ->description(fn (MessageTemplate $record) => Str::limit(t($record->subject) ?: t($record->body), 80)),
                TextColumn::make('channel')->label(__('Channel'))->badge()->formatStateUsing(fn ($state) => __('admin.marketing.channels.'.$state)),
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
                EditAction::make(),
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
        $vars = [
            'name' => 'Rahim Uddin', 'first_name' => 'Rahim', 'email' => $to, 'phone' => $to, 'site' => t(setting('general.site_name')),
            'site_url' => url('/'), 'coupon' => 'TEST10', 'product' => 'Sample product', 'product_url' => url('/'), 'order_number' => '10001',
            'order_total' => money(1500, 'BDT', false), 'pay_url' => url('/'), 'cart_url' => url('/cart'), 'downloads_url' => url('/'),
            'review_url' => url('/'), 'expires_on' => now()->addWeek()->translatedFormat('j F Y'), 'unsubscribe_url' => null,
            'order_url' => url('/'), 'login_email' => $to, 'default_password' => 'Sheba123456',
        ];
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
