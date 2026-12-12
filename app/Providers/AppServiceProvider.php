<?php

namespace App\Providers;

use App\Mail\Transports\ProviderChainTransport;
use App\Models\Category;
use App\Models\EmailLog;
use App\Models\Menu;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use App\Services\Geo\GeoLocator;
use App\Services\Mail\MailSetup;
use App\Services\Mail\TemplatedMailChannel;
use App\Services\Tracking\PageScripts;
use App\Support\CurrencyManager;
use App\Support\Settings;
use App\Support\Storefront;
use App\Support\VisitorContext;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\MailManager;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->app->scoped(PageScripts::class);
        // Staff wording from Admin → Channels → E-mail templates, and failures in the e-mail log.
        $this->app->bind(MailChannel::class, TemplatedMailChannel::class);
    }

    public function boot(): void
    {
        // Catch N+1 queries while developing; never in production.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Admin uploads (media library, product files) up to 100 MB; Livewire's own default is 12 MB.
        if (config('livewire.temporary_file_upload.rules') === null) {
            config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:102400']]);
        }

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(8)->letters()->numbers()
            : Password::min(8));

        // Admins pass every permission check.
        Gate::before(fn ($user, string $ability) => $user instanceof User && $user->isAdmin() ? true : null);

        // REST API: 120 calls a minute per key (or per IP without one).
        RateLimiter::for('api-key', fn (Request $request) => Limit::perMinute(120)
            ->by('api:'.(($request->bearerToken() ?? $request->header('X-Api-Key')) ? hash('sha256', (string) ($request->bearerToken() ?? $request->header('X-Api-Key'))) : $request->ip())));

        // Menus link to these records by id: refresh the cached menus when one changes or is removed.
        foreach ([Page::class, Category::class, Product::class, Post::class] as $model) {
            $model::saved(fn () => Menu::flush());
            $model::deleted(fn () => Menu::flush());
        }

        $this->applyRuntimeSettings();
        $this->registerAuthLogging();

        // Menus and home sections are cached; rebuild them when the catalogue changes.
        foreach ([Product::class, Category::class, Tag::class] as $model) {
            $model::saved(fn () => Storefront::flush());
            $model::deleted(fn () => Storefront::flush());
        }

        // E-mail driver from Admin → Settings → E-mail (own server SMTP, PHP mail, API providers with failover), read only when mail is used.
        $this->app->afterResolving('mail.manager', function (MailManager $mail) {
            MailSetup::register($mail);
            MailSetup::apply();
        });
    }

    /** Timezone can be changed from the admin without touching .env. */
    protected function applyRuntimeSettings(): void
    {
        try {
            if ($tz = setting('general.timezone')) {
                config(['app.timezone' => $tz]);
                date_default_timezone_set($tz);
            }

        } catch (Throwable) {
            // Database not ready (fresh install): keep .env values.
        }
    }

    /** Sign-ins, sign-outs and failed attempts go to the activity log (Admin → Activity log). */
    protected function registerAuthLogging(): void
    {
        Event::listen(MessageSent::class, function (MessageSent $event) {
            $message = $event->message;
            foreach ($message->getTo() as $address) {
                EmailLog::record($address->getAddress(), $message->getSubject(),
                    $event->data['__laravel_notification'] ?? ($event->data['__laravel_mailable'] ?? 'mail'));
            }
            ProviderChainTransport::$lastProvider = null;
        });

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
