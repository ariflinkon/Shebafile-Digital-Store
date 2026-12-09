<?php

namespace App\Filament\Pages\Settings;

use App\Services\Mail\MailSetup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mail: which service sends the store's e-mail (own server like WordPress, Brevo or SendLayer), a separate choice
 * for marketing e-mail, and a spam check of the domain's DNS records.
 */
class MailSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $slug = 'settings/mail';

    protected static ?int $navigationSort = 5;

    public static function group(): string
    {
        return 'mail';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.mail');
    }

    public function getTitle(): string
    {
        return __('admin.settings.mail');
    }

    public static function driverOptions(): array
    {
        return [
            'smtp' => __('Website server: my mailbox (SMTP)'),
            'php' => __('Website server: PHP mail() (like WordPress)'),
            'brevo' => 'Brevo',
            'sendlayer' => 'SendLayer',
            'env' => __('.env file (developer setting)'),
        ];
    }

    public static function driverDescriptions(): array
    {
        return [
            'smtp' => __('Recommended. Sends through your own mailbox (e.g. hello@shebafile.com on Hostinger), signed with your domain\'s DKIM. Best inbox rate, no extra cost.'),
            'php' => __('The hosting sends it directly, like a fresh WordPress site. No password needed, but more often lands in spam: use only with SPF, DKIM and DMARC set.'),
            'brevo' => __('Brevo\'s e-mail API. Good for campaigns; free plan 300 e-mails a day. Authenticate your domain in Brevo first.'),
            'sendlayer' => __('SendLayer\'s e-mail API (by the WP Mail SMTP team). Verify your domain in SendLayer first.'),
            'env' => __('Uses MAIL_* from the .env file.'),
        ];
    }

    protected function fields(): array
    {
        $uses = fn (string $driver) => fn (Get $get) => $get('driver') === $driver || $get('marketing_driver') === $driver;

        return [
            Section::make(__('Sending service'))->schema([
                Radio::make('driver')->label(__('Order, account and support e-mail goes through'))->live()->required()
                    ->options(static::driverOptions())->descriptions(static::driverDescriptions())
                    ->default(fn () => MailSetup::driver()),
                Select::make('marketing_driver')->label(__('Marketing e-mail (campaigns, abandoned cart, automations) goes through'))->live()->native(false)
                    ->options(['same' => __('The same service')] + collect(static::driverOptions())->except('env')->all())
                    ->helperText(__('Tip: keep order e-mail on your own server and send campaigns through Brevo or SendLayer, so a campaign never slows or blocks order e-mail.')),
            ]),
            Section::make(__('Your mailbox (SMTP)'))->columns(3)->visible($uses('smtp'))
                ->description(__('Hostinger: hPanel → Emails → create hello@shebafile.com, then use smtp.hostinger.com, port 465, SSL and that mailbox\'s password.'))
                ->schema([
                    TextInput::make('host')->label(__('SMTP server'))->placeholder('smtp.hostinger.com')->required($uses('smtp')),
                    Select::make('scheme')->label(__('Security'))->native(false)->selectablePlaceholder(false)
                        ->options(['smtps' => 'SSL (465)', 'smtp' => 'STARTTLS (587)']),
                    TextInput::make('port')->label(__('Port'))->numeric()->placeholder('465'),
                    TextInput::make('username')->label(__('Mailbox (login)'))->email()->required($uses('smtp')),
                    TextInput::make('password')->label(__('Mailbox password'))->password()->revealable()->helperText(static::secretHint('password')),
                ]),
            Section::make('Brevo')->visible($uses('brevo'))->schema([
                TextInput::make('brevo_key')->label(__('API key (v3)'))->password()->revealable()
                    ->helperText(__('Brevo → SMTP & API → API keys.').' '.static::secretHint('brevo_key')),
            ]),
            Section::make('SendLayer')->visible($uses('sendlayer'))->schema([
                TextInput::make('sendlayer_key')->label(__('API key'))->password()->revealable()
                    ->helperText(__('SendLayer → Settings → API keys.').' '.static::secretHint('sendlayer_key')),
            ]),
            Section::make(__('Sender'))->columns(3)->schema([
                TextInput::make('from_address')->label(__('From address'))->email()->required()
                    ->helperText(__('Must be on your own domain. With SMTP, use the mailbox itself or an alias of it.')),
                TextInput::make('from_name')->label(__('From name')),
                TextInput::make('reply_to')->label(__('Reply-to address'))->email()->helperText(__('Optional: where customer replies go.')),
            ]),
            Section::make(__('Spam check'))
                ->description(__('Inboxes check these DNS records before they trust your e-mail. Add any record marked missing in hPanel → Domains → DNS, then press "Check again". DNS changes can take a few hours.'))
                ->schema([
                    View::make('filament.mail-deliverability')->viewData(fn () => ['rows' => app(MailSetup::class)->check(), 'domain' => MailSetup::domain()]),
                    Grid::make(2)->schema([
                        TextInput::make('dkim_selector')->label(__('DKIM selector (optional)'))->placeholder('hostingermail1')
                            ->helperText(__('Only if your provider uses an unusual name.')),
                    ]),
                    Actions::make([
                        Action::make('recheck')->label(__('Check again'))->icon('heroicon-o-arrow-path')->color('gray')->link()
                            ->action(fn () => app(MailSetup::class)->check(null, true)),
                    ]),
                ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        $data['override'] = ($data['driver'] ?? null) === 'smtp'; // keeps the old switch in step
        if (filled($data['port'] ?? null)) {
            $data['port'] = (int) $data['port'];
        }

        return $data;
    }

    public function save(): void
    {
        parent::save();
        MailSetup::refresh();
        app(MailSetup::class)->check(null, true);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')->label(__('Send test e-mail'))->icon('heroicon-o-paper-airplane')->color('gray')
                ->schema([
                    TextInput::make('to')->label(__('Send to'))->email()->required()->default(fn () => auth('admin')->user()?->email)
                        ->helperText(__('Tip: send to a Gmail address and check that it lands in the inbox, not spam.')),
                    Radio::make('which')->label(__('Through'))->inline()->default('orders')
                        ->options(['orders' => __('Order e-mail service'), 'marketing' => __('Marketing e-mail service')]),
                ])
                ->action(function (array $data) {
                    MailSetup::refresh();
                    $mailer = $data['which'] === 'marketing' ? MailSetup::marketingMailer() : (string) config('mail.default');
                    try {
                        Mail::mailer($mailer)->raw(
                            t(setting('general.site_name')).": e-mail works.\n\nSent through: {$mailer}\nFrom: ".config('mail.from.address'),
                            fn ($m) => $m->to($data['to'])->subject(t(setting('general.site_name')).' test e-mail')
                        );
                        Notification::make()->title(__('Sent to :email through :mailer', ['email' => $data['to'], 'mailer' => $mailer]))->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title(__('Sending failed'))->body(mb_substr($e->getMessage(), 0, 300))->danger()->persistent()->send();
                    }
                }),
        ];
    }
}
