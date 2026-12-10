<?php

namespace App\Services\Delivery;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Shares private Google Drive files with buyers through a Google service account.
 * Setup: create a service account (Google Cloud → IAM → Service accounts → Keys → JSON), paste the JSON in
 * Settings → Delivery, and share each Drive file or folder with the service account's e-mail as "Editor".
 */
class GoogleDrive
{
    protected const API = 'https://www.googleapis.com/drive/v3/files/';

    public function configured(): bool
    {
        return $this->account() !== null;
    }

    /** The service account's e-mail (shown in the admin so the owner can share folders with it). */
    public function accountEmail(): ?string
    {
        return $this->account()['client_email'] ?? null;
    }

    /**
     * Give $email view access. Returns the permission id. Without a Google account on that e-mail, Google
     * only allows sharing with an invitation e-mail, so $notifyFallback retries once with Google's own notification.
     */
    public function grant(string $driveId, string $email, bool $notifyFallback = true): string
    {
        $send = fn (bool $notify) => Http::withToken($this->token())->timeout(20)
            ->post(self::API.rawurlencode($driveId).'/permissions?'.http_build_query([
                'sendNotificationEmail' => $notify ? 'true' : 'false', 'supportsAllDrives' => 'true', 'fields' => 'id',
            ]), ['role' => 'reader', 'type' => 'user', 'emailAddress' => $email]);

        $response = $send(false);
        if ($response->status() === 400 && $notifyFallback && str_contains($response->body(), 'invalidSharingRequest')) {
            $response = $send(true);
        }

        return (string) $response->throw()->json('id');
    }

    public function revoke(string $driveId, string $permissionId): void
    {
        $response = Http::withToken($this->token())->timeout(20)
            ->delete(self::API.rawurlencode($driveId).'/permissions/'.rawurlencode($permissionId).'?supportsAllDrives=true');
        if ($response->status() !== 404) { // already gone is fine
            $response->throw();
        }
    }

    /** Short-lived OAuth token from a signed service-account JWT (cached as a plain string). */
    protected function token(): string
    {
        $account = $this->account() ?? throw new RuntimeException('Google Drive service account is not set (Settings → Delivery).');

        return Cache::remember('drive.token.'.md5($account['client_email']), 3000, function () use ($account) {
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $now = time();
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/drive',
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            if (! openssl_sign($unsigned, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('The service account private key is not valid.');
            }

            try {
                return (string) Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.$b64($signature),
                ])->throw()->json('access_token');
            } catch (RequestException $e) {
                throw new RuntimeException('Google refused the service account: '.mb_substr($e->response->body(), 0, 200));
            }
        });
    }

    /** @return array{client_email: string, private_key: string}|null */
    protected function account(): ?array
    {
        $json = json_decode((string) setting('delivery.drive_service_account'), true);

        return is_array($json) && filled($json['client_email'] ?? null) && filled($json['private_key'] ?? null) ? $json : null;
    }
}
