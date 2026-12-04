<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Checkout\PaymentService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Customers sometimes pay and close the tab before coming back. This asks the
 * gateway again about open payments: every run for the first hour, hourly up to 2 days.
 * Scheduled every 5 minutes (routes/console.php).
 */
class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile {--limit=50}';

    protected $description = 'Re-check open payments with the gateway';

    public function handle(PaymentService $payments): int
    {
        $open = Payment::query()
            ->whereIn('status', ['initiated', 'pending'])
            ->whereNotNull('redirect_url')
            ->where('created_at', '<=', now()->subMinutes(2))
            ->where('created_at', '>=', now()->subDays(2))
            ->where(fn ($q) => $q->whereNull('verified_at')
                ->orWhere(fn ($q) => $q->where('created_at', '>=', now()->subHour())->where('verified_at', '<=', now()->subMinutes(4)))
                ->orWhere('verified_at', '<=', now()->subHour()))
            ->oldest('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $settled = 0;
        foreach ($open as $payment) {
            try {
                $payments->confirm($payment, 'reconcile');
                $settled += $payment->fresh()->isFinal() ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info("Checked {$open->count()} open payments, {$settled} settled.");

        return self::SUCCESS;
    }
}
