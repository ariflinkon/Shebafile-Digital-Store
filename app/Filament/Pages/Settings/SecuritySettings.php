<?php

namespace App\Filament\Pages\Settings;

use App\Services\Security\Captcha;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/** CAPTCHA (Cloudflare Turnstile) and checkout fraud rules. */
class SecuritySettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $slug = 'settings/security';

    public static function group(): string
    {
        return 'security';
    }

    public static function getNavigationLabel(): string
    {
        return __('Security & fraud');
    }

    public function getTitle(): string
    {
        return __('Security & fraud');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('CAPTCHA (Cloudflare Turnstile)'))
                ->description(__('Free from Cloudflare: create a widget at dash.cloudflare.com → Turnstile and paste the two keys. Real people usually see only a tick.'))
                ->columns(2)->schema([
                    Toggle::make('captcha_enabled')->label(__('Turn on CAPTCHA'))->columnSpanFull(),
                    TextInput::make('turnstile_site_key')->label(__('Site key'))->maxLength(100),
                    TextInput::make('turnstile_secret')->label(__('Secret key'))->password()->revealable()->maxLength(100),
                    CheckboxList::make('captcha_forms')->label(__('Use it on'))->columns(3)->columnSpanFull()
                        ->default(Captcha::FORMS)
                        ->options([
                            'checkout' => __('Checkout'), 'register' => __('Sign up'), 'login' => __('Log in'),
                            'support' => __('Support / contact form'), 'review' => __('Reviews'),
                        ]),
                ]),
            Section::make(__('Checkout fraud rules'))->columns(2)->schema([
                TextInput::make('max_orders_per_ip_hour')->label(__('Most orders from one internet connection per hour'))->numeric()->minValue(0)->default(10)
                    ->helperText(__('0 = no limit.')),
                TextInput::make('max_unpaid_per_email_day')->label(__('Most unpaid orders for one e-mail per day'))->numeric()->minValue(0)->default(5)
                    ->helperText(__('0 = no limit.')),
                Toggle::make('block_disposable_emails')->label(__('Refuse throw-away e-mail addresses (mailinator, yopmail …)'))->default(true)->columnSpanFull(),
                Textarea::make('blocked_email_domains')->label(__('Also refuse these e-mail domains'))->rows(3)->columnSpanFull()
                    ->helperText(__('One per line, e.g. example.com. To block one person, use Customers → Blocklist.')),
            ]),
        ];
    }
}
