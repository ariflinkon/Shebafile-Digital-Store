<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Settings\MailSettings;
use App\Services\Mail\MailSetup;
use Filament\Widgets\Widget;

/** Which e-mail API provider is sending now, and how much of each one's daily / monthly / contact limit is used. */
class EmailProviderUsage extends Widget
{
    protected static ?int $sort = 5;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.email-provider-usage';

    /** Shown only to staff who manage e-mail settings, and only when the API providers are in use. */
    public static function canView(): bool
    {
        $drivers = [MailSetup::normalize((string) setting('mail.driver')), MailSetup::normalize((string) setting('mail.marketing_driver'))];

        return MailSettings::canAccess() && in_array('providers', $drivers, true);
    }

    protected function getViewData(): array
    {
        return ['providers' => MailSettings::usageRows(), 'url' => MailSettings::getUrl()];
    }
}
