<?php

namespace App\Notifications;

use App\Models\Review;
use App\Notifications\Concerns\SentByMailAndSite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email au vendeur : un acheteur l'a noté, il peut répondre une fois (RG-28, RG-29).
 */
class ReviewReceived extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Review $review) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => 'Nouvel avis : '.$this->review->rating.'/5',
            'body' => 'Vous pouvez y répondre une fois.',
            'url' => route('orders.show', $this->review->order_id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Nouvel avis : '.$this->review->rating.'/5')
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line($this->review->order->buyer->username.' vous a donné la note de '.$this->review->rating.'/5 pour la commande n° '.$this->review->order_id.'.')
            ->line('Vous pouvez répondre une fois à cet avis : votre réponse sera publique.')
            ->action('Voir l\'avis', route('orders.show', $this->review->order_id));
    }
}
