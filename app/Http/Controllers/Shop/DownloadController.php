<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\DownloadLog;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\ProductFile;
use App\Services\Delivery\DeliveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads. Buyers only ever see signed, expiring links:
 *  - the e-mail links to the order's download page (valid for some days),
 *  - each file on that page is a short-lived link that checks the limit and
 *    expiry, counts the download and logs it.
 */
class DownloadController extends Controller
{
    public function __construct(protected DeliveryService $delivery) {}

    /** Order download page, opened from the delivery e-mail. */
    public function order(Request $request, Order $order): View
    {
        if (! $request->hasValidSignature()) {
            // Old e-mail link: let the customer ask for a fresh one.
            return view('shop.downloads-expired', ['order' => $order]);
        }
        abort_unless($order->isPaid(), 404);

        return view('shop.downloads', [
            'order' => $order,
            'entitlements' => $this->delivery->entitlementsFor($order),
            'licenses' => $order->licenses()->with('product')->get(),
        ]);
    }

    /** Fresh delivery e-mail for an expired link. Same answer whether or not the details match. */
    public function resend(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $key = 'delivery-resend:'.$order->id;

        if ($order->isPaid()
            && hash_equals(mb_strtolower((string) $order->customer_email), mb_strtolower($data['email']))
            && ! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 3600);
            $this->delivery->sendDeliveryEmail($order);
        }

        return back()->with('status', __('delivery.resent'));
    }

    /** One file. */
    public function file(Request $request, Entitlement $entitlement, ProductFile $file): Response
    {
        abort_unless($file->product_id === $entitlement->product_id && $file->is_active, 404);
        abort_unless($file->variant_id === null || $entitlement->files()->contains('id', $file->id), 404);

        if ($reason = $entitlement->blockReason()) {
            return response()->view('shop.download-blocked', ['reason' => $reason, 'entitlement' => $entitlement->load('product')], 403);
        }

        // Download managers and resumed downloads hit the link several times: count it once per 15 minutes.
        $repeat = DownloadLog::query()
            ->where('entitlement_id', $entitlement->id)->where('product_file_id', $file->id)
            ->where('ip_address', $request->ip())->where('created_at', '>=', now()->subMinutes(15))->exists();

        if (! $repeat) {
            $entitlement->increment('downloads_used', 1, ['last_downloaded_at' => now()]);
        }
        DownloadLog::create([
            'entitlement_id' => $entitlement->id,
            'product_file_id' => $file->id,
            'user_id' => auth('web')->id(),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        if ($file->isExternal()) {
            return redirect()->away($file->external_url);
        }

        $disk = Storage::disk($file->disk ?: 'local');
        abort_unless($file->path && $disk->exists($file->path), 404);

        return $disk->download($file->path, $this->filename($file), [
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    protected function filename(ProductFile $file): string
    {
        $base = basename((string) $file->path);
        $extension = pathinfo($base, PATHINFO_EXTENSION);

        // Uploaded names are kept; fall back to the file's title if the stored name is a random hash.
        return preg_match('/^[A-Za-z0-9]{30,}\./', $base) && $extension
            ? Str::slug($file->name).'.'.$extension
            : $base;
    }
}
