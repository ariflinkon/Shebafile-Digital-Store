<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\System\SystemTools;
use App\Filament\Resources\AffiliatePayouts\AffiliatePayoutResource;
use App\Filament\Resources\Affiliates\AffiliateResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use App\Filament\Resources\SmsMessages\SmsMessageResource;
use App\Filament\Resources\Tickets\TicketResource;
use App\Filament\Resources\Webhooks\WebhookResource;
use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Models\Order;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Models\Ticket;
use App\Models\WebhookDelivery;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Everything waiting for staff, in one place: support, reviews, affiliates, orders on hold, failed webhooks and jobs, offline senders. */
class NeedsAttention extends Widget
{
    protected static ?int $sort = 0;

    /** Counts are cached, so it renders with the page instead of after it. */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.needs-attention';

    /** key => [label, resource/page class, icon, colour] */
    protected function definitions(): array
    {
        return [
            'tickets' => [__('Support tickets waiting for a reply'), TicketResource::class, 'heroicon-o-lifebuoy', 'danger'],
            'on_hold' => [__('Orders on hold'), OrderResource::class, 'heroicon-o-pause-circle', 'warning'],
            'reviews' => [__('Reviews to approve'), ReviewResource::class, 'heroicon-o-star', 'warning'],
            'questions' => [__('Product questions to answer'), ProductQuestionResource::class, 'heroicon-o-question-mark-circle', 'warning'],
            'affiliates' => [__('Affiliate applications'), AffiliateResource::class, 'heroicon-o-user-plus', 'info'],
            'payouts' => [__('Affiliate payout requests'), AffiliatePayoutResource::class, 'heroicon-o-banknotes', 'info'],
            'webhooks' => [__('Failed webhook deliveries (7 days)'), WebhookResource::class, 'heroicon-o-bolt-slash', 'danger'],
            'outbox' => [__('SMS / WhatsApp waiting to be sent'), SmsMessageResource::class, 'heroicon-o-chat-bubble-left-right', 'gray'],
            'senders' => [__('SMS phones / WhatsApp servers offline'), SmsDeviceResource::class, 'heroicon-o-signal-slash', 'danger'],
            'jobs' => [__('Failed background jobs'), SystemTools::class, 'heroicon-o-exclamation-triangle', 'danger'],
        ];
    }

    /** Counts are shared by all staff and cached for a minute, so the dashboard stays fast. */
    public static function counts(): array
    {
        return Cache::remember('dashboard.attention', 60, function () {
            $safe = fn (callable $count) => rescue($count, 0, false);

            return [
                'tickets' => $safe(fn () => Ticket::query()->whereIn('status', ['open', 'on_hold'])->where('last_reply_by', 'customer')->count()),
                'on_hold' => $safe(fn () => Order::query()->where('status', 'on_hold')->count()),
                'reviews' => $safe(fn () => Review::query()->where('status', 'pending')->count()),
                'questions' => $safe(fn () => ProductQuestion::query()->where('status', 'pending')->count()),
                'affiliates' => $safe(fn () => Affiliate::query()->where('status', 'pending')->count()),
                'payouts' => $safe(fn () => AffiliatePayout::query()->where('status', 'requested')->count()),
                'webhooks' => $safe(fn () => WebhookDelivery::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count()),
                'outbox' => $safe(fn () => SmsMessage::query()->where('status', 'queued')->count()),
                'senders' => $safe(fn () => SmsDevice::query()->where('is_active', true)->whereNotNull('token_hash')
                    ->where(fn ($query) => $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinutes(15)))->count()),
                'jobs' => $safe(fn () => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0),
            ];
        });
    }

    protected function getViewData(): array
    {
        $counts = static::counts();
        $items = [];
        foreach ($this->definitions() as $key => [$label, $class, $icon, $color]) {
            if (! ($counts[$key] ?? 0)) {
                continue;
            }
            try {
                $allowed = method_exists($class, 'canAccess') && ! method_exists($class, 'canViewAny') ? $class::canAccess() : $class::canViewAny();
                if (! $allowed) {
                    continue;
                }
                $items[] = ['label' => $label, 'count' => $counts[$key], 'icon' => $icon, 'color' => $color, 'url' => $class::getUrl()];
            } catch (Throwable) {
                // A screen the staff member cannot open is simply left out.
            }
        }

        return ['items' => $items];
    }
}
