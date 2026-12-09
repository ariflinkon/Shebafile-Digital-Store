<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\LicenseActivation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * License API for the software we sell.
 *
 *   POST /api/v1/licenses/activate    {key, instance}  → registers a domain/device
 *   POST /api/v1/licenses/deactivate  {key, instance}  → frees the slot
 *   POST /api/v1/licenses/check       {key, instance?} → is the license usable (and this instance active)?
 *
 * "instance" is whatever identifies one installation: a domain name or a device id.
 * Optional "product" (product id or SKU) makes sure the key belongs to that product.
 */
class LicenseController extends Controller
{
    public function activate(Request $request): JsonResponse
    {
        [$license, $instance] = $this->resolve($request, requireInstance: true);
        if ($license instanceof JsonResponse) {
            return $license;
        }

        return DB::transaction(function () use ($license, $instance, $request) {
            $license = License::query()->whereKey($license->id)->lockForUpdate()->first();
            $activation = $license->activations()->where('instance', $instance)->first();

            if (! $activation) {
                $used = $license->activations()->count();
                if ($license->activation_limit !== null && $used >= $license->activation_limit) {
                    return $this->answer($license, false, 'activation_limit_reached', 409);
                }
                $activation = $license->activations()->create(['instance' => $instance, 'ip_address' => $request->ip()]);
            }
            $activation->update(['last_checked_at' => now(), 'ip_address' => $request->ip()]);

            return $this->answer($license, true, 'activated');
        });
    }

    public function deactivate(Request $request): JsonResponse
    {
        [$license, $instance] = $this->resolve($request, requireInstance: true, allowUnusable: true);
        if ($license instanceof JsonResponse) {
            return $license;
        }

        $deleted = $license->activations()->where('instance', $instance)->delete();

        return $this->answer($license, (bool) $deleted, $deleted ? 'deactivated' : 'not_activated', $deleted ? 200 : 404);
    }

    public function check(Request $request): JsonResponse
    {
        [$license, $instance] = $this->resolve($request, requireInstance: false);
        if ($license instanceof JsonResponse) {
            return $license;
        }

        if ($instance !== null) {
            $activation = $license->activations()->where('instance', $instance)->first();
            if (! $activation) {
                return $this->answer($license, false, 'not_activated', 404);
            }
            $activation->update(['last_checked_at' => now()]);
        }

        return $this->answer($license, true, 'valid');
    }

    /** @return array{0: License|JsonResponse, 1: ?string} */
    protected function resolve(Request $request, bool $requireInstance, bool $allowUnusable = false): array
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:64'],
            'instance' => [$requireInstance ? 'required' : 'nullable', 'string', 'max:190'],
            'product' => ['nullable', 'string', 'max:64'],
        ]);
        $instance = isset($data['instance']) ? mb_strtolower(trim($data['instance'])) : null;

        $license = License::query()->with('product:id,sku,name')->where('key', strtoupper(trim($data['key'])))->first();
        $product = $data['product'] ?? null;
        if (! $license || ($product !== null && ! in_array($product, [(string) $license->product_id, (string) $license->product?->sku], true))) {
            return [response()->json(['success' => false, 'code' => 'invalid_key'], 404), $instance];
        }
        if (! $allowUnusable && ! $license->isUsable()) {
            return [$this->answer($license, false, $license->state(), 403), $instance];
        }

        return [$license, $instance];
    }

    protected function answer(License $license, bool $success, string $code, int $status = 200): JsonResponse
    {
        $used = LicenseActivation::query()->where('license_id', $license->id)->count();

        return response()->json([
            'success' => $success,
            'code' => $code,
            'license' => [
                'status' => $license->state(),
                'product' => t($license->product?->name, 'en'),
                'expires_at' => $license->expires_at?->toIso8601String(),
                'activation_limit' => $license->activation_limit,
                'activations' => $used,
                'activations_left' => $license->activation_limit === null ? null : max(0, $license->activation_limit - $used),
            ],
        ], $status);
    }
}
