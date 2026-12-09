<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\CaptureAttribution;
use App\Http\Middleware\EnsureEmailIsVerifiedWhenRequired;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\ResolveVisitorContext;
use App\Http\Middleware\TrackAffiliate;
use App\Services\Tracking\Identity;
use App\Support\Seo\NotFoundHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hostinger / Cloudflare sit in front of the app: trust their forwarded headers
        // so request()->ip() and HTTPS detection are correct.
        $middleware->trustProxies(at: '*');

        // Pixel cookies (_fbp, _ga, _ttp …) and the consent choice are set by JavaScript: read them as they are.
        $middleware->encryptCookies(except: Identity::COOKIES);

        $middleware->web(append: [
            ResolveVisitorContext::class,
            MaintenanceMode::class,
            CaptureAttribution::class,
            TrackAffiliate::class,
        ]);

        $middleware->alias([
            'verified.when_required' => EnsureEmailIsVerifiedWhenRequired::class,
            'api.token' => AuthenticateApiToken::class,
        ]);

        // Storefront guests are sent to the storefront login.
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('account.dashboard'));

        // Payment gateways post back without a CSRF token; they are verified server-side instead.
        // Mail providers' one-click unsubscribe posts without one too (the link is signed).
        $middleware->preventRequestForgery(except: ['payment/*/return/*', 'payment/*/ipn', 'webhooks/*', 'm/unsubscribe/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Page not found: follow an SEO redirect if there is one, otherwise log the URL.
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof NotFoundHttpException || $e instanceof ModelNotFoundException) {
                return app(NotFoundHandler::class)->handle($request);
            }

            return null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
