<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * REST API keys (Admin → Integrations → API keys). `api.token:orders:read` also checks the key's ability.
 * last_used_at is written at most once a minute, so busy n8n flows do not write on every call.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $token = ApiToken::findValid($request->bearerToken() ?? $request->header('X-Api-Key'));
        if (! $token) {
            return response()->json(['error' => ['code' => 'UNAUTHORIZED', 'message' => 'Missing, wrong, expired or revoked API key.']], 401);
        }
        if ($ability && ! $token->can($ability)) {
            return response()->json(['error' => ['code' => 'FORBIDDEN', 'message' => "This key lacks the {$ability} permission."]], 403);
        }
        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
