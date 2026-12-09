<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Storefront maintenance switch from Admin → Settings → General. Works on
 * shared hosting without SSH (unlike `php artisan down`). Staff signed in to
 * the admin panel still see the site; payment callbacks and webhooks always pass.
 */
class MaintenanceMode
{
    protected array $except = ['payment/*', 'webhooks/*', 'up'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! setting('general.maintenance', false) || $request->is($this->except)) {
            return $next($request);
        }

        if (auth('admin')->user()?->isStaff()) {
            return $next($request);
        }

        return response()->view('maintenance', [], 503)->header('Retry-After', '600');
    }
}
