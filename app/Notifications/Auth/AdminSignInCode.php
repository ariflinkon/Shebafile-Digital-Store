<?php

namespace App\Notifications\Auth;

use Filament\Auth\MultiFactor\Email\Notifications\VerifyEmailAuthentication;
use SensitiveParameter;

/**
 * The admin 2FA e-mail code, sent immediately instead of through the queue
 * (on Hostinger the queue runs from cron once a minute, too slow for a sign-in code).
 */
class AdminSignInCode extends VerifyEmailAuthentication
{
    public function __construct(#[SensitiveParameter] string $code, int $codeExpiryMinutes)
    {
        parent::__construct($code, $codeExpiryMinutes);
        $this->onConnection('sync');
    }
}
