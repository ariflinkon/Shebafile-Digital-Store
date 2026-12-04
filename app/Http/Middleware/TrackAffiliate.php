<?php

namespace App\Http\Middleware;

use App\Services\Affiliates\AffiliateService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** ?ref=CODE on any storefront page: remember the affiliate for the next purchase (last click wins). */
class TrackAffiliate
{
    public function __construct(protected AffiliateService $affiliates) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $request->query->has('ref') && ($code = $this->affiliates->trackVisit($request))) {
            $response->headers->setCookie(cookie(AffiliateService::COOKIE, $code, 60 * 24 * max(1, (int) setting('affiliates.cookie_days', 30))));
        }

        return $response;
    }
}
