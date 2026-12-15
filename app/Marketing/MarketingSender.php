<?php

namespace App\Marketing;

use App\Jobs\SendMarketingMessage;
use App\Marketing\Channels\Channel;
use App\Marketing\Channels\EmailChannel;
use App\Marketing\Channels\GatewayChannel;
use App\Models\AbandonedCart;
use App\Models\Entitlement;
use App\Models\MarketingMessage;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\OrderCredentials;
use App\Services\Delivery\DeliveryService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Throwable;

/** Builds, queues and delivers marketing messages on e-mail, SMS and WhatsApp. */
class MarketingSender
{
    public function channel(string $name): Channel
    {
        return match ($name) {
            'sms', 'whatsapp' => app(GatewayChannel::class, ['channel' => $name]),
            default => app(EmailChannel::class),
        };
    }

    /** Where a message for this person on this channel goes, or null if we cannot / may not send. */
    public function recipient(string $channel, ?User $user, ?Model $subject, bool $requireConsent): ?string
    {
        if ($user && $user->status !== User::STATUS_ACTIVE) {
            return null;
        }

        if ($channel === 'email') {
            $consent = $user ? $user->email_marketing_consent
                : (($subject instanceof AbandonedCart || $subject instanceof Order) && $subject->marketing_consent);
            if ($requireConsent && ! $consent) {
                return null;
            }

            return $user?->email ?? match (true) {
                $subject instanceof Order => $subject->customer_email,
                $subject instanceof AbandonedCart => $subject->email,
                default => null,
            };
        }

        // SMS / WhatsApp: always with consent (marketing only).
        $consent = $user ? $user->phone_marketing_consent
            : (($subject instanceof AbandonedCart || $subject instanceof Order) && $subject->marketing_consent);
        if (! $consent) {
            return null;
        }

        return $user?->phone ?: match (true) {
            $subject instanceof Order => $subject->customer_phone,
            $subject instanceof AbandonedCart => $subject->phone,
            default => null,
        };
    }

    /** Create the message row and queue it. Returns null when there is nobody to send to. */
    public function queue(array $attributes, ?CarbonInterface $at = null): ?MarketingMessage
    {
        if (blank($attributes['recipient'] ?? null)) {
            return null;
        }
        $message = MarketingMessage::create($attributes);
        $job = SendMarketingMessage::dispatch($message->id);
        if ($at && $at->isFuture()) {
            $job->delay($at);
        }

        return $message;
    }

    /** Send one queued message (called by the job). */
    public function deliver(MarketingMessage $message): void
    {
        if ($message->status !== 'queued') {
            return;
        }
        $message->loadMissing(['campaign.template', 'automation.template', 'user', 'subject']);
        $template = $message->campaign?->template ?? $message->automation?->template;
        $channel = $this->channel($message->channel);

        if (! $template || ! $channel->available()) {
            $message->update(['status' => 'skipped', 'error' => 'channel or template not available']);

            return;
        }
        // Consent may have been withdrawn since the message was queued.
        $requireConsent = $message->campaign_id !== null || (bool) $message->automation?->require_consent;
        if (! $this->recipient($message->channel, $message->user, $message->subject, $requireConsent)) {
            $message->update(['status' => 'skipped', 'error' => 'no consent / unsubscribed']);

            return;
        }

        $locale = $message->user?->locale ?: ($message->subject?->locale ?? null) ?: config('app.locale');
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            $vars = $this->variables($message);
            $content = $template->render($vars, $locale);
            $result = $channel->send($message, $template, $content, $vars);
        } catch (Throwable $e) {
            $result = ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 480)];
            report($e);
        } finally {
            app()->setLocale($previous);
        }

        $message->update([
            'status' => $result['ok'] ? 'sent' : 'failed',
            'sent_at' => $result['ok'] ? now() : null,
            // An e-mail counts as delivered once the mail server accepts it; SMS / WhatsApp report it from the phone.
            'delivered_at' => $result['ok'] && $message->channel === 'email' ? now() : null,
            'provider_id' => $result['provider_id'] ?? null,
            'error' => $result['error'] ?? null,
            'subject_line' => isset($content['subject']) ? mb_substr((string) $content['subject'], 0, 250) : null,
        ]);
    }

    /** Values for {variables}. Links to our site carry UTM tags. */
    public function variables(MarketingMessage $message): array
    {
        $user = $message->user;
        $subject = $message->subject;
        $utmCampaign = $message->campaign?->utm_campaign ?? ($message->automation ? 'auto-'.$message->automation->trigger : null);
        $link = fn (?string $url) => $url ? Links::utm($url, $message->channel, $utmCampaign) : null;

        $name = $user?->name ?? match (true) {
            $subject instanceof Order => $subject->customer_name,
            $subject instanceof AbandonedCart => $subject->name,
            default => null,
        };
        $vars = [
            'name' => $name ?: __('marketing.friend'),
            'first_name' => $name ? strtok($name, ' ') : __('marketing.friend'),
            'email' => $user?->email,
            'phone' => $user?->phone,
            'site' => t(setting('general.site_name')),
            'site_url' => $link(url('/')),
            'coupon' => $message->campaign?->coupon_code ?? $message->automation?->coupon_code,
            'unsubscribe_url' => $user ? URL::signedRoute('marketing.unsubscribe', ['user' => $user->id, 'channel' => $message->channel]) : null,
        ];

        if ($subject instanceof Order) {
            $credentials = app(OrderCredentials::class);
            $product = $subject->items()->with('product')->first()?->product;
            $vars += [
                'order_number' => $subject->number,
                'order_total' => money($subject->total, 'BDT', false),
                'pay_url' => $link(route('order.received', ['order' => $subject->number, 'key' => $subject->order_key])),
                'downloads_url' => $subject->isPaid() ? $link(app(DeliveryService::class)->downloadsUrl($subject)) : null,
                'product' => $product ? t($product->name) : null,
                'product_url' => $product ? $link($product->url()) : null,
                'review_url' => $product ? $link($product->url().'#reviews') : null,
                'order_url' => $link(route('order.received', ['order' => $subject->number, 'key' => $subject->order_key])),
                // Account made at checkout: e-mail = username, plus the generated password while it is still in use.
                'login_email' => $subject->user?->email ?? $subject->customer_email,
                'default_password' => $password = $credentials->defaultPassword($subject),
                'set_password_url' => $subject->user && $credentials->canSetPassword($subject, true) ? $credentials->setPasswordUrl($subject, true) : null,
                'own_password' => ! $password && $subject->user?->hasPassword() && ! $subject->user->must_set_password,
            ];
        } elseif ($subject instanceof AbandonedCart) {
            $vars += [
                'cart_url' => $link($subject->recoverUrl()),
                'order_total' => money($subject->value, 'BDT', false),
            ];
        } elseif ($subject instanceof Entitlement) {
            $vars += [
                'product' => t($subject->product?->name),
                'product_url' => $subject->product ? $link($subject->product->url()) : null,
                'expires_on' => $subject->expires_at?->translatedFormat('j F Y'),
                'downloads_url' => $link(route('account.downloads')),
            ];
        }

        return $vars;
    }
}
