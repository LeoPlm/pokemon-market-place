<?php

namespace App\Notifications;

use App\Enums\DisputeDecision;
use App\Models\Dispute;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email à l'acheteur et au vendeur : décision du modérateur sur le litige, avec sa justification (RG-26).
 */
class DisputeResolved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Dispute $dispute) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $decision = $this->dispute->decision;

        return (new MailMessage)
            ->subject('Litige tranché : commande n° '.$this->dispute->order_id)
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line('Décision : '.($decision?->label() ?? '').'.')
            ->line('Justification : '.$this->dispute->justification)
            ->line($decision === DisputeDecision::RefundBuyer
                ? 'L\'acheteur est intégralement remboursé, frais de protection compris.'
                : 'Le paiement est versé au vendeur.')
            ->action('Voir le litige', route('disputes.show', $this->dispute));
    }
}
