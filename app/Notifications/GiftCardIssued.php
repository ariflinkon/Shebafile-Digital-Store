<?php

namespace App\Notifications;

use App\Models\GiftCard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The gift card code: to the buyer after payment, or to the person it is sent to. */
class GiftCardIssued extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public GiftCard $card, public bool $forBuyer = false)
    {
        $this->locale = $card->locale ?: config('app.locale');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $value = money($this->card->initial_value, 'BDT', false);
        $mail = (new MailMessage)->subject($this->forBuyer
            ? __('affiliates.gift.subject_buyer', ['value' => $value])
            : __('affiliates.gift.subject', ['name' => $this->card->sender_name ?: 'ShebaFile', 'value' => $value]));

        $mail->greeting(__('affiliates.gift.hello', ['name' => $this->forBuyer ? $this->card->sender_name : $this->card->recipient_name]));
        if (! $this->forBuyer && filled($this->card->message)) {
            $mail->line('“'.$this->card->message.'”');
        }
        $mail->line($this->forBuyer ? __('affiliates.gift.line_buyer', ['value' => $value]) : __('affiliates.gift.line', ['value' => $value]))
            ->line(__('affiliates.gift.code', ['code' => $this->card->code]));
        if ($this->card->expires_at) {
            $mail->line(__('affiliates.gift.expires', ['date' => $this->card->expires_at->translatedFormat('j F Y')]));
        }

        return $mail->action(__('affiliates.gift.shop'), url('/'))
            ->line($this->forBuyer ? __('affiliates.gift.send_hint') : __('affiliates.gift.use_hint'));
    }
}
