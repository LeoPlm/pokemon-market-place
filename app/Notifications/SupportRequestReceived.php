<?php

namespace App\Notifications;

use App\Models\SupportRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email à l'adresse du SAV : nouvelle réclamation (RG-27). « Répondre » écrit directement au demandeur.
 */
class SupportRequestReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SupportRequest $request) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->request;

        return (new MailMessage)
            ->subject('[SAV] '.$r->subject)
            ->replyTo($r->email, $r->name)
            ->line('De : '.$r->name.' <'.$r->email.'>')
            ->line($r->order_id ? 'Commande concernée : n° '.$r->order_id : 'Aucune commande rattachée.')
            ->line($r->message)
            ->action('Voir les réclamations', route('backoffice.support'));
    }
}
