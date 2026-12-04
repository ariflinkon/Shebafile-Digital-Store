<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Geo\GeoLocator;
use App\Support\CurrencyManager;
use App\Support\Settings;
use App\Support\VisitorContext;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->singleton(CurrencyManager::class);
        $this->app->singleton(GeoLocator::class);
        // One per request (also correct under Octane / queue workers).
        $this->app->scoped(VisitorContext::class);
    }

    public function boot(): void
    {
        // Catch N+1 queries while developing; never in production.
        Model::preventLazyLoading(! $this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(8)->letters()->numbers()
            : Password::min(8));

        // Admins pass every permission check.
        Gate::before(fn ($user, string $ability) => $user instanceof User && $user->isAdmin() ? true : null);

        $this->applyRuntimeSettings();
        $this->registerAuthLogging();

        // Menus and home sections are cached; rebuild them when the catalogue changes.
        foreach ([\App\Models\Product::class, \App\Models\Category::class, \App\Models\Tag::class, \App\Models\Page::class] as $model) {
            $model::saved(fn () => \App\Support\Storefront::flush());
            $model::deleted(fn () => \App\Support\Storefront::flush());
        }
    }

    /** Mail (SMTP) and timezone can be changed from the admin without touching .env. */
    protected function applyRuntimeSettings(): void
    {
        try {
            if ($tz = setting('general.timezone')) {
                config(['app.timezone' => $tz]);
                date_default_timezone_set($tz);
            }

            if (setting('mail.override')) {
                config([
                    'mail.default' => 'smtp',
                    'mail.mailers.smtp.host' => setting('mail.host'),
                    'mail.mailers.smtp.port' => (int) setting('mail.port', 465),
                    'mail.mailers.smtp.scheme' => setting('mail.scheme'),
                    'mail.mailers.smtp.username' => setting('mail.username'),
                    'mail.mailers.smtp.password' => setting('mail.password'),
                    'mail.from.address' => setting('mail.from_address'),
                    'mail.from.name' => setting('mail.from_name'),
                ]);
            }
        } catch (Throwable) {
            // Database not ready (fresh install): keep .env values.
        }
    }

    /** Sign-ins, sign-outs and failed attempts go to the activity log (Admin → Activity log). */
    protected function registerAuthLogging(): void
    {
        Event::listen(Login::class, function (Login $event) {
            if ($event->guard === 'admin' && $event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->saveQuietly();
                activity('auth')->performedOn($event->user)->causedBy($event->user)
                    ->withProperties(['method' => 'admin_panel', 'ip' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 255)])
                    ->log('admin_login');
            }
        });

        Event::listen(Logout::class, function (Logout $event) {
            if ($event->user instanceof User) {
                activity('auth')->performedOn($event->user)->causedBy($event->user)
                    ->withProperties(['guard' => $event->guard])->log('logout');
            }
        });

        Event::listen(Failed::class, function (Failed $event) {
            $log = activity('auth');
            if ($event->user instanceof User) {
                $log->performedOn($event->user);
            }
            $log->withProperties([
                'guard' => $event->guard,
                'email' => $event->credentials['email'] ?? null,
                'ip' => request()->ip(),
            ])->log('login_failed');
        });
    }
}
