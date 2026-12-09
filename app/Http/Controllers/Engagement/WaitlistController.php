<?php

namespace App\Http\Controllers\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\WaitlistEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Notify me when it's available" for coming-soon and pre-order products. */
class WaitlistController extends Controller
{
    public function store(Request $request, string $product): RedirectResponse|JsonResponse
    {
        $user = $request->user('web');
        $request->merge(['email' => strtolower(trim((string) ($request->input('email') ?: $user?->email)))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'name' => ['nullable', 'string', 'max:120'],
            'website' => ['prohibited'], // honeypot
        ]);

        $found = Product::query()->whereIn('status', ['published', 'scheduled'])
            ->where(fn ($query) => is_numeric($product) ? $query->whereKey($product) : $query->where('slug', $product))
            ->firstOrFail();

        if (! $found->acceptsWaitlist()) {
            $message = __('waitlist.closed');

            return $request->expectsJson() ? response()->json(['message' => $message, 'url' => $found->url()], 422) : back()->with('status', $message);
        }

        WaitlistEntry::query()->firstOrCreate(
            ['product_id' => $found->id, 'email' => $data['email']],
            ['user_id' => $user?->id, 'name' => $data['name'] ?? $user?->name, 'locale' => app()->getLocale()],
        );

        // Same answer whether or not the address was already on the list.
        $message = __('waitlist.joined');

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('status', $message);
    }
}
