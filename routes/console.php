<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduler
|--------------------------------------------------------------------------
| Hostinger shared hosting cannot keep a queue worker running, so a single
| cron entry runs the scheduler every minute (see DEPLOY.md):
|
|   * * * * * cd /home/USER/domains/shebafile.com/shebafile && php artisan schedule:run >> /dev/null 2>&1
|
| The scheduler then drains the database queue (e-mail delivery, pixel events,
| marketing sends) in short bursts.
*/

Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3 --backoff=30')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();
Schedule::command('activitylog:clean --force')->weekly();
Schedule::command('model:prune')->daily();

// Payments: re-check open payments (customer closed the tab before returning), cancel stale unpaid orders.
Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('orders:expire-pending')->hourly()->withoutOverlapping(30);

// Marketing: scheduled campaigns + automations (abandoned cart, unpaid order, follow-up, expiring access, win-back).
// Every minute so short delays (1–5 minutes) are on time; 0-minute order_paid automations run at once (RunInstantOrderAutomations).
Schedule::command('marketing:dispatch')->everyMinute()->withoutOverlapping(15);

// Database backup every night (keeps 7). Hostinger also keeps its own daily backups of files + database.
Schedule::command('shebafile:backup --keep=7')->dailyAt('03:30')->withoutOverlapping(60);

// Heartbeat: Admin → System shows when the cron last ran (a stopped cron means no e-mails are sent).
Schedule::call(fn () => cache()->forever('system.scheduler_last_run', now()->timestamp))->name('scheduler-heartbeat')->everyMinute();

// Support: close answered tickets with no customer reply after N days (Settings → Support tickets).
Schedule::command('support:close-stale')->dailyAt('04:10');

// Affiliates: commissions become payable after the refund window (Settings → Affiliates).
Schedule::command('affiliates:approve-due')->dailyAt('04:20');

// Own SMS / WhatsApp gateway: re-queue unreported messages; keep the built-in WhatsApp server ready (docs/whatsapp-gateway-api.md).
Schedule::command('shebafile:sms-maintain')->everyMinute()->withoutOverlapping(5);
Schedule::command('shebafile:whatsapp')->everyMinute()->withoutOverlapping(5);

// Pre-orders reaching their release date get delivered; waitlists of products that became available get one e-mail.
Schedule::command('shebafile:release-products')->everyTenMinutes()->withoutOverlapping(15);
Schedule::command('shebafile:sync-memberships')->dailyAt('04:30')->withoutOverlapping(60);

// Private Google Drive delivery: remove access of expired purchases, retry failed shares.
Schedule::command('shebafile:drive-sync')->dailyAt('04:40')->withoutOverlapping(30);
