<?php

namespace App\Filament\Pages\Settings;

use App\Services\Mail\BrandedMail;
use App\Services\Mail\EmailProviders;
use App\Services\Mail\MailSetup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mail: which service sends the store's e-mail (own server like WordPress, or the API providers Brevo, Sender.net,
 * Mailjet, Mailtrap and Resend in priority order with limits and automatic failover), a separate choice for marketing
 * e-mail, provider usage, and a spam check of the domain's DNS records.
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
            'providers' => __('E-mail API providers with automatic failover (Brevo, Sender.net, Mailjet, Mailtrap, Resend)'),
            'env' => __('.env file (developer setting)'),
        ];
    }

    public static function driverDescriptions(): array
    {
        return [
            'smtp' => __('Recommended. Sends through your own mailbox (e.g. hello@shebafile.com on Hostinger), signed with your domain\'s DKIM. Best inbox rate, no extra cost.'),
            'php' => __('The hosting sends it directly, like a fresh WordPress site. No password needed, but more often lands in spam: use only with SPF, DKIM and DMARC set.'),
            'providers' => __('Uses the first provider in your order that is under its daily, monthly and contact limits. When one reaches a limit or answers with a quota error, e-mail goes through the next. Verify your domain in each provider first.'),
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
                    ->helperText(__('Tip: keep order e-mail on your own server and send campaigns through the API providers, so a campaign never slows or blocks order e-mail.')),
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
            Section::make(__('E-mail API providers'))->visible($uses('providers'))
                ->description(__('Choose the order (Primary, Secondary, 3rd …) and the limits of each free plan. Counts reset daily and monthly; unique contacts count every different recipient a provider has sent to. 0 = no limit.'))
                ->schema([
                    View::make('filament.mail-provider-usage')->viewData(fn () => ['providers' => static::usageRows()]),
                    ...collect(EmailProviders::PROVIDERS)->map(fn (array $def, string $key) => Section::make($def['label'])->compact()->collapsible()->collapsed(fn () => ! (EmailProviders::all()[$key]['configured'] ?? false))
                        ->columns(['default' => 2, 'lg' => 4])
                        ->schema([
                            Toggle::make("providers.$key.enabled")->label(__('Use this provider'))->default(true)->inline(false),
                            Select::make("providers.$key.priority")->label(__('Priority'))->native(false)->selectablePlaceholder(false)
                                ->options(collect(EmailProviders::SLOTS)->map(fn ($label, $slot) => __($label))->all())
                                ->default(array_search($key, array_keys(EmailProviders::PROVIDERS)) + 1),
                            ...collect($def['secrets'])->map(fn (string $secret) => TextInput::make($secret)
                                ->label(str_ends_with($secret, '_secret') ? __('Secret key') : __('API key'))->password()->revealable()
                                ->helperText(static::providerHint($key).' '.static::secretHint($secret)))->all(),
                            TextInput::make("providers.$key.daily_limit")->label(__('Daily send limit'))->numeric()->minValue(0)->default($def['daily'])->placeholder((string) $def['daily']),
                            TextInput::make("providers.$key.monthly_limit")->label(__('Monthly send limit'))->numeric()->minValue(0)->default($def['monthly'])->placeholder((string) $def['monthly']),
                            TextInput::make("providers.$key.contact_limit")->label(__('Unique contact limit'))->numeric()->minValue(0)->default($def['contacts'])->placeholder((string) $def['contacts']),
                        ]))->values()->all(),
                ]),
            Section::make(__('E-mail design'))->schema([
                Radio::make('template_style')->label(__('Layout of order and account e-mails'))->options(BrandedMail::styleOptions())
                    ->default('classic')->columns(2)
                    ->helperText(__('Every store e-mail uses this layout. A template in Messaging → Order & account e-mails can choose another one.')),
                Grid::make(3)->schema([
                    Radio::make('template_align')->label(__('Text and buttons'))->options(BrandedMail::alignOptions())->default('left'),
                    Radio::make('template_theme')->label(__('Version'))->options(BrandedMail::themeOptions())->default('light'),
                    Toggle::make('template_menu')->label(__('Menu links under the logo (centred)'))->inline(false),
                ]),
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

    /** @return list<array<string, mixed>> */
    public static function usageRows(): array
    {
        return collect(EmailProviders::all())->map(fn (array $p) => $p + ['usage' => EmailProviders::usage($p['key']), 'status' => EmailProviders::status($p)])->values()->all();
    }

    protected static function providerHint(string $key): string
    {
        return match ($key) {
            'brevo' => __('Brevo → SMTP & API → API keys (v3).'),
            'sender' => __('Sender.net → Settings → API access tokens.'),
            'mailjet' => __('Mailjet → Account settings → API key management.'),
            'mailtrap' => __('Mailtrap → Sending Domains → Integration → API token.'),
            'resend' => __('Resend → API Keys.'),
        };
    }

    protected function mutateBeforeFill(array $values): array
    {
        $values['driver'] = MailSetup::normalize($values['driver'] ?? MailSetup::driver());
        $values['marketing_driver'] = MailSetup::normalize($values['marketing_driver'] ?? 'same');
        foreach (EmailProviders::all() as $key => $p) {
            $values['providers'][$key] = ['enabled' => $p['enabled'], 'priority' => $p['priority'], 'daily_limit' => $p['daily'], 'monthly_limit' => $p['monthly'], 'contact_limit' => $p['contacts']];
        }

        return parent::mutateBeforeFill($values);
    }

    protected function mutateBeforeSave(array $data): array
    {
        // Two providers in the same slot: keep the chosen order and number them 1 … 5 again.
        if (is_array($data['providers'] ?? null)) {
            $keys = array_keys(EmailProviders::PROVIDERS);
            $ordered = collect($data['providers'])->only($keys)
                ->sortBy(fn ($p, $key) => [(int) ($p['priority'] ?? 9), array_search($key, $keys)])->keys()->values();
            foreach ($ordered as $i => $key) {
                $data['providers'][$key]['priority'] = $i + 1;
                $data['providers'][$key]['enabled'] = (bool) ($data['providers'][$key]['enabled'] ?? false);
                foreach (['daily_limit', 'monthly_limit', 'contact_limit'] as $limit) {
                    $data['providers'][$key][$limit] = max(0, (int) ($data['providers'][$key][$limit] ?? 0));
                }
            }
        }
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
