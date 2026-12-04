<?php

namespace App\Support\Seo;

use App\Models\NotFoundLog;
use App\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

/**
 * Runs only when a page is not found (no cost on normal pages): follows a redirect
 * if there is one, otherwise notes the missing URL for Admin → SEO.
 */
class NotFoundHandler
{
    /** Bot scans that are not worth logging. */
    protected const IGNORE = '~(^/(wp-|xmlrpc|\.well-known|\.env|\.git|cgi-bin|vendor/|phpmyadmin))|\.(php|asp|aspx|jsp|cgi|env|sql|bak|zip|ini|log)$~i';

    public function handle(Request $request): ?RedirectResponse
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || $request->is('api/*', 'livewire*', config('shebafile.admin_path').'*')) {
            return null;
        }

        try {
            $path = Redirect::normalize($request->getPathInfo());
            if ($target = Redirect::map()[$path] ?? null) {
                [$to, $status, $id] = $target;
                Redirect::query()->whereKey($id)->update(['hits' => DB::raw('hits + 1'), 'last_hit_at' => now()]);
                $query = $request->getQueryString();
                $url = str_starts_with($to, 'http') ? $to : url($to);

                return new RedirectResponse($query && ! str_contains($url, '?') ? $url.'?'.$query : $url, $status);
            }

            $this->log($request, $path);
        } catch (Throwable $e) {
            report($e); // never turn a 404 into a 500
        }

        return null;
    }

    protected function log(Request $request, string $path): void
    {
        if (! setting('seo.log_404', true) || mb_strlen($path) > 500 || preg_match(self::IGNORE, $path)) {
            return;
        }
        $updated = NotFoundLog::query()->where('path', $path)
            ->update(['hits' => DB::raw('hits + 1'), 'last_seen_at' => now(), 'updated_at' => now()]);
        if (! $updated) {
            NotFoundLog::query()->insertOrIgnore([
                'path' => $path,
                'hits' => 1,
                'referer' => Str::limit((string) $request->headers->get('referer'), 490, '') ?: null,
                'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
