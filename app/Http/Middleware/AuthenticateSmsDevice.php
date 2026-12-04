<?php

namespace App\Http\Middleware;

use App\Models\SmsDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Phones and WhatsApp servers send "Authorization: Bearer <device token>"; only its SHA-256 is stored. */
class AuthenticateSmsDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $device = $token !== '' ? SmsDevice::where('token_hash', SmsDevice::hashToken($token))->first() : null;
        if (! $device) {
            return response()->json(['ok' => false, 'error' => ['code' => 'UNAUTHORIZED', 'message' => 'Unknown or revoked device token. Pair the phone again.']], 401);
        }
        if (! $device->is_active) {
            return response()->json(['ok' => false, 'error' => ['code' => 'DISABLED', 'message' => 'This phone is switched off in the admin.']], 403);
        }
        $device->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->saveQuietly();
        $request->attributes->set('sms_device', $device);

        return $next($request);
    }
}
