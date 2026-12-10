<?php

namespace App\Notifications;

use App\Models\Dispute;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email au vendeur : l'acheteur a ouvert un litige, les fonds sont gelés (RG-25).
 */
class DisputeOpened extends Notification implements ShouldQueue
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
        return (new MailMessage)
            ->subject('Litige ouvert sur la commande n° '.$this->dispute->order_id)
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line('L\'acheteur a ouvert un litige : '.mb_strtolower($this->dispute->reason->label()).'.')
            ->line('Le paiement reste bloqué jusqu\'à la décision d\'un modérateur. Vous pouvez donner votre version dans le litige.')
            ->action('Voir le litige', route('disputes.show', $this->dispute));
    }
}
