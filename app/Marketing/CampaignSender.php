<?php

namespace App\Marketing;

use App\Models\Campaign;
use App\Models\MarketingMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sends a campaign: picks the segment's customers who agreed to this channel and queues one
 * message each, spread out to `marketing.sends_per_minute`. Safe to run twice (nobody gets two).
 */
class CampaignSender
{
    public function __construct(protected MarketingSender $sender) {}

    /** Customers who would receive this campaign now. */
    public function audience(Campaign $campaign): Builder
    {
        $query = $campaign->segment ? $campaign->segment->users() : User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'customer'))->where('status', User::STATUS_ACTIVE);

        return $campaign->channel === 'email'
            ? $query->where('email_marketing_consent', true)
            : $query->where('phone_marketing_consent', true)->whereNotNull('phone')->where('phone', '!=', '');
    }

    public function start(Campaign $campaign): int
    {
        if (! in_array($campaign->status, ['scheduled', 'sending', 'draft'], true)) {
            return 0;
        }
        $campaign->forceFill(['status' => 'sending', 'started_at' => $campaign->started_at ?? now()])->save();

        $perMinute = max(1, (int) setting('marketing.sends_per_minute', 60));
        $already = $campaign->messages()->count();
        $queued = 0;

        $this->audience($campaign)
            ->whereNotIn('users.id', MarketingMessage::query()->select('user_id')->where('campaign_id', $campaign->id)->whereNotNull('user_id'))
            ->chunkById(500, function ($users) use ($campaign, $perMinute, $already, &$queued) {
                foreach ($users as $user) {
                    $recipient = $this->sender->recipient($campaign->channel, $user, null, true);
                    $slot = intdiv($already + $queued, $perMinute);
                    $message = $this->sender->queue([
                        'campaign_id' => $campaign->id,
                        'user_id' => $user->id,
                        'subject_type' => $user->getMorphClass(),
                        'subject_id' => $user->id,
                        'channel' => $campaign->channel,
                        'recipient' => (string) $recipient,
                    ], $slot > 0 ? now()->addMinutes($slot) : null);
                    if ($message) {
                        $queued++;
                    }
                }
            }, 'users.id', 'id');

        $campaign->forceFill(['recipients_count' => $already + $queued])->save();
        $this->finishIfDone($campaign);

        return $queued;
    }

    public function finishIfDone(Campaign $campaign): void
    {
        if ($campaign->status === 'sending' && ! $campaign->messages()->where('status', 'queued')->exists()) {
            $campaign->forceFill(['status' => 'sent', 'finished_at' => now()])->save();
        }
    }

    public function cancel(Campaign $campaign): void
    {
        $campaign->messages()->where('status', 'queued')->update(['status' => 'skipped', 'error' => 'campaign cancelled']);
        $campaign->forceFill(['status' => 'cancelled', 'finished_at' => now()])->save();
    }
}
