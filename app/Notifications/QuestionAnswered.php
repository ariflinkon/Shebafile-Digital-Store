<?php

namespace App\Notifications;

use App\Models\ProductQuestion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Your question about X has an answer." */
class QuestionAnswered extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ProductQuestion $question)
    {
        $this->locale = $question->locale ?: config('app.locale');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $product = $this->question->product;

        return (new MailMessage)
            ->subject(__('reviews.answered.subject', ['product' => t($product->name)]))
            ->greeting(__('reviews.answered.greeting', ['name' => $this->question->askerName()]))
            ->line(__('reviews.answered.question').' '.$this->question->question)
            ->line(__('reviews.answered.answer').' '.$this->question->answer)
            ->action(__('reviews.answered.button'), $product->url().'#questions');
    }
}
