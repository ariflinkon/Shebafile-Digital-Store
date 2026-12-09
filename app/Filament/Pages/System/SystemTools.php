<?php

namespace App\Filament\Pages\System;

use App\Filament\Support\PlacedInNavigation;
use App\Services\System\DatabaseBackup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

/** Health at a glance: cron, queue, failed jobs, backups, cache, the latest errors. */
class SystemTools extends Page
{
    use PlacedInNavigation;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static string|UnitEnum|null $navigationGroup = 'system';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'system';

    protected string $view = 'filament.pages.system-tools';

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('system.manage');
    }

    public static function getNavigationLabel(): string
    {
        return __('System health');
    }

    public function getTitle(): string
    {
        return __('System health');
    }

    protected function getViewData(): array
    {
        $lastRun = cache('system.scheduler_last_run');

        return [
            'cron' => $lastRun ? now()->diffInMinutes(now()->setTimestamp((int) $lastRun)) : null,
            'lastRun' => $lastRun ? now()->setTimestamp((int) $lastRun) : null,
            'pending' => DB::table('jobs')->count(),
            'oldestJob' => DB::table('jobs')->min('created_at'),
            'failed' => DB::table('failed_jobs')->orderByDesc('id')->limit(10)->get(['id', 'queue', 'payload', 'exception', 'failed_at']),
            'failedCount' => DB::table('failed_jobs')->count(),
            'backups' => app(DatabaseBackup::class)->list(),
            'log' => $this->logTail(),
            'info' => [
                'PHP' => PHP_VERSION,
                'Laravel' => app()->version(),
                __('Environment') => app()->environment(),
                __('Debug mode') => config('app.debug') ? __('ON (turn off on the live site)') : __('off'),
                __('Database') => DB::connection()->getDriverName(),
                __('Queue') => config('queue.default'),
                __('Cache') => config('cache.default'),
                __('Mail') => config('mail.default'),
            ],
        ];
    }

    /** The last 40 error lines of today's / the main log. */
    protected function logTail(): array
    {
        $file = collect([storage_path('logs/laravel-'.now()->format('Y-m-d').'.log'), storage_path('logs/laravel.log')])->first(fn ($f) => is_file($f));
        if (! $file) {
            return [];
        }
        $size = filesize($file);
        $handle = fopen($file, 'r');
        fseek($handle, max(0, $size - 200_000));
        $text = (string) stream_get_contents($handle);
        fclose($handle);
        preg_match_all('/^\[\d{4}-\d\d-\d\d[^\]]*\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY|WARNING): .{0,300}/m', $text, $m);

        return array_reverse(array_slice($m[0], -40));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backup')->label(__('Back up database now'))->icon('heroicon-o-circle-stack')
                ->action(function () {
                    try {
                        $file = app(DatabaseBackup::class)->create();
                        activity('system')->causedBy(auth('admin')->user())->log('backup created');
                        Notification::make()->title(__('Backup saved: :file', ['file' => basename($file)]))->success()->send();
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->title(__('Backup failed'))->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('clearCache')->label(__('Clear cache'))->icon('heroicon-o-arrow-path')->color('gray')
                ->requiresConfirmation()->modalDescription(__('Clears cached settings, pages, routes and views. Use after changing .env or uploading new code.'))
                ->action(function () {
                    Artisan::call('optimize:clear');
                    activity('system')->causedBy(auth('admin')->user())->log('cache cleared');
                    Notification::make()->title(__('Cache cleared.'))->success()->send();
                }),
            Action::make('retryFailed')->label(__('Retry failed jobs'))->icon('heroicon-o-play')->color('gray')
                ->visible(fn () => DB::table('failed_jobs')->exists())
                ->action(function () {
                    Artisan::call('queue:retry', ['id' => ['all']]);
                    Notification::make()->title(__('Failed jobs sent back to the queue.'))->success()->send();
                }),
            Action::make('flushFailed')->label(__('Delete failed jobs'))->icon('heroicon-o-trash')->color('danger')
                ->visible(fn () => DB::table('failed_jobs')->exists())->requiresConfirmation()
                ->action(fn () => Artisan::call('queue:flush')),
        ];
    }

    public function downloadBackup(string $name): ?StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $path = DatabaseBackup::DIR.'/'.basename($name);
        if (! str_ends_with($path, '.sql.gz') || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        activity('system')->causedBy(auth('admin')->user())->withProperties(['file' => basename($name)])->log('backup downloaded');

        return Storage::disk('local')->download($path);
    }

    public function deleteBackup(string $name): void
    {
        abort_unless(static::canAccess(), 403);
        Storage::disk('local')->delete(DatabaseBackup::DIR.'/'.basename($name));
        Notification::make()->title(__('Backup deleted.'))->success()->send();
    }
}
