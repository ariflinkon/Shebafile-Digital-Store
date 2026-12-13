<?php

namespace App\Http\Controllers;

use App\Marketing\Links;
use App\Models\MarketingMessage;
use App\Models\User;
use App\Notifications\ConfirmSubscription;
use App\Services\Auth\AccountProvisioner;
use App\Services\Integrations\Payloads;
use App\Services\Tracking\Identity;
use App\Services\Tracking\Tracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/** Open pixel, click redirect, unsubscribe and newsletter sign-up (double opt-in). */
class MarketingController extends Controller
{
    /** 1×1 transparent GIF. */
    protected const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function open(string $token): Response
    {
        MarketingMessage::query()->where('token', $token)->whereNull('opened_at')->update(['opened_at' => now()]);

        return response(base64_decode(self::PIXEL), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /** Signed per link, so this can never be used to send people to someone else's site. */
    public function click(Request $request, string $token): RedirectResponse
    {
        $url = (string) $request->query('u');
        $valid = preg_match('~^https?://~i', $url) && hash_equals(Links::signature($token, $url), (string) $request->query('s'));
        if (! $valid) {
            return redirect()->route('home');
        }

        if ($message = MarketingMessage::query()->where('token', $token)->first()) {
            $message->forceFill([
                'clicks' => $message->clicks + 1,
                'clicked_at' => $message->clicked_at ?? now(),
                'opened_at' => $message->opened_at ?? now(),
            ])->saveQuietly();
        }

        return redirect()->away($url);
    }

    /** Short tracked link from an SMS or WhatsApp message. */
    public function link(string $token, int $n): RedirectResponse
    {
        $message = MarketingMessage::query()->where('token', $token)->first();
        $url = $message?->links[$n - 1] ?? null;
        if (! $url) {
            return redirect()->route('home');
        }
        $message->forceFill([
            'clicks' => $message->clicks + 1,
            'clicked_at' => $message->clicked_at ?? now(),
            'opened_at' => $message->opened_at ?? now(),
            'delivered_at' => $message->delivered_at ?? now(),
        ])->saveQuietly();

        return redirect()->away($url);
    }

    public function unsubscribeForm(Request $request, User $user, string $channel): View
    {
        return view('marketing.unsubscribe', ['user' => $user, 'channel' => $channel, 'done' => false, 'action' => $request->fullUrl()]);
    }

    /** Form button and the mail providers' one-click unsubscribe (RFC 8058) both post here. */
    public function unsubscribe(Request $request, User $user, string $channel): View|Response
    {
        $field = $channel === 'email' ? 'email_marketing_consent' : 'phone_marketing_consent';
        $user->forceFill([$field => false, $field.'_at' => null])->saveQuietly();
        activity('marketing')->performedOn($user)->withProperties(['channel' => $channel])->log('unsubscribed');

        if (! $request->has('_token')) {
            return response('', 200); // one-click from Gmail / Yahoo
        }

        return view('marketing.unsubscribe', ['user' => $user, 'channel' => $channel, 'done' => true, 'action' => null]);
    }

    /** Newsletter / lead form: POST email (+ name). */
    public function subscribe(Request $request, AccountProvisioner $accounts): RedirectResponse|JsonResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'name' => ['nullable', 'string', 'max:120'],
            'website' => ['prohibited'], // honeypot
        ]);

        $user = $accounts->findByEmail($data['email']);
        if (! $user?->email_marketing_consent) {
            if (setting('marketing.double_opt_in', true)) {
                $url = URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), array_filter([
                    'email' => $data['email'], 'name' => $data['name'] ?? null, 'lang' => app()->getLocale(),
                ]));
                Notification::route('mail', $data['email'])->notify(new ConfirmSubscription($url));
            } else {
                // Single opt-in: nobody proved they own the address, so a new account stays unverified.
                $this->confirmFor($data['email'], $data['name'] ?? null, $accounts, $request, emailVerified: false);
            }
        }

        // Same answer whether or not the address was already subscribed.
        $message = __(setting('marketing.double_opt_in', true) ? 'marketing.check_inbox' : 'marketing.subscribed');

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('status', $message);
    }

    public function confirm(Request $request, AccountProvisioner $accounts): View
    {
        // Signed link from the confirmation e-mail: opening it proves the address.
        $this->confirmFor((string) $request->query('email'), $request->query('name'), $accounts, $request, emailVerified: true);

        return view('marketing.subscribed');
    }

    protected function confirmFor(string $email, ?string $name, AccountProvisioner $accounts, Request $request, bool $emailVerified): void
    {
        $user = $accounts->findByEmail($email)
            ?? $accounts->createCustomer($email, array_filter(['name' => $name]), 'newsletter', emailVerified: $emailVerified);

        if ($user->email_marketing_consent) {
            return;
        }
        $user->forceFill(['email_marketing_consent' => true, 'email_marketing_consent_at' => now()])->saveQuietly();
        webhook('subscriber.confirmed', fn () => ['customer' => Payloads::customer($user), 'source' => 'newsletter']);

        app(Tracker::class)->track('Lead', ['content_name' => 'newsletter', 'currency' => 'BDT', 'value' => 0],
            'lead-newsletter-'.$user->id, Identity::fromRequest($request, $user));
    }
}
