<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Tracking\Identity;
use App\Services\Tracking\Tracker;
use Illuminate\Auth\Events\Registered;

/** CompleteRegistration for real sign-ups (not accounts made quietly at guest checkout or by import). */
class TrackRegistration
{
    public function __construct(protected Tracker $tracker) {}

    public function handle(Registered $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || in_array($user->source, ['guest_checkout', 'import', 'admin', 'newsletter'], true) || app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        $this->tracker->track('CompleteRegistration', ['method' => $user->source, 'currency' => 'BDT', 'value' => 0],
            identity: Identity::fromRequest(request(), $user));
    }
}
