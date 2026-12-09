<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;

/** Customer accounts and Google / Facebook app keys. Staff 2FA is always on and not configurable. */
class AuthSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    protected static ?string $slug = 'settings/login';

    protected static ?int $navigationSort = 4;

    public static function group(): string
    {
        return 'auth';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.auth');
    }

    public function getTitle(): string
    {
        return __('admin.settings.auth');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Customer accounts'))->columns(2)->schema([
                Toggle::make('registration_enabled')->label(__('Allow new registrations')),
                Toggle::make('require_email_verification')->label(__('Require e-mail verification')),
                Toggle::make('auto_link_social_accounts')->label(__('Link Google/Facebook to an existing account with the same e-mail')),
                Toggle::make('guest_checkout')->label(__('Allow guest checkout')),
                Toggle::make('auto_create_account_after_guest_checkout')->label(__('Create an account automatically after guest checkout')),
            ]),
            Section::make(__('Google'))->columns(2)->schema([
                Toggle::make('google_enabled')->label(__('Enable “Continue with Google”'))->columnSpanFull(),
                TextInput::make('google_client_id')->label(__('Client ID')),
                TextInput::make('google_client_secret')->label(__('Client secret'))->password()->revealable()
                    ->helperText(static::secretHint('google_client_secret')),
                Text::make(fn () => __('Authorized redirect URI').': '.route('social.callback', 'google'))->columnSpanFull(),
            ]),
            Section::make(__('Facebook'))->columns(2)->schema([
                Toggle::make('facebook_enabled')->label(__('Enable “Continue with Facebook”'))->columnSpanFull(),
                TextInput::make('facebook_client_id')->label(__('App ID')),
                TextInput::make('facebook_client_secret')->label(__('App secret'))->password()->revealable()
                    ->helperText(static::secretHint('facebook_client_secret')),
                Text::make(fn () => __('Valid OAuth redirect URI').': '.route('social.callback', 'facebook'))->columnSpanFull(),
            ]),
        ];
    }
}
