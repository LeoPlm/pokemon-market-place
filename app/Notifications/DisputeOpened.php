<?php

namespace App\Notifications;

use App\Models\Dispute;
use App\Notifications\Concerns\SentByMailAndSite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email au vendeur : l'acheteur a ouvert un litige, les fonds sont gelés (RG-25).
 */
class DisputeOpened extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Dispute $dispute) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => 'Litige ouvert : commande n° '.$this->dispute->order_id,
            'body' => $this->dispute->reason->label(),
            'url' => route('disputes.show', $this->dispute),
        ];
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
