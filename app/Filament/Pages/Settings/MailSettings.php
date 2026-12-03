<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** SMTP for all transactional e-mail (order delivery, receipts, password resets). */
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

    protected function fields(): array
    {
        return [
            Section::make(__('SMTP'))->columns(2)->schema([
                Toggle::make('override')->label(__('Use these settings instead of the .env file'))->columnSpanFull(),
                TextInput::make('host')->label(__('SMTP host'))->default('smtp.hostinger.com'),
                TextInput::make('port')->label(__('Port'))->numeric()->default(465),
                Select::make('scheme')->label(__('Encryption'))->options(['smtps' => 'SSL (465)', 'smtp' => 'STARTTLS / none (587)'])->native(false),
                TextInput::make('username')->label(__('Username')),
                TextInput::make('password')->label(__('Password'))->password()->revealable()->helperText(static::secretHint('password')),
                TextInput::make('from_address')->label(__('From address'))->email(),
                TextInput::make('from_name')->label(__('From name')),
            ]),
        ];
    }

    protected function formActions(): array
    {
        return [
            ...parent::formActions(),
            Action::make('test')->label(__('Send test e-mail'))->color('gray')
                ->action(function () {
                    $to = auth('admin')->user()->email;
                    try {
                        Mail::raw('ShebaFile SMTP test: it works.', fn ($m) => $m->to($to)->subject('ShebaFile test e-mail'));
                        Notification::make()->title(__('Sent to :email', ['email' => $to]))->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title(__('Sending failed'))->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
        ];
    }
}
