<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email à l'auteur d'un contenu masqué par la modération, avec le motif (RG-12).
 */
class ContentHidden extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Listing|Comment $content, public string $reason) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $what = $this->content instanceof Listing
            ? 'Votre annonce « '.$this->content->card->title().' »'
            : 'Votre commentaire sur l\'annonce « '.$this->content->listing->card->title().' »';

        return (new MailMessage)
            ->subject('Contenu masqué par la modération')
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line($what.' a été masqué(e) par l\'équipe de modération.')
            ->line('Motif : '.$this->reason)
            ->line('Une question ? Répondez via le formulaire de contact du site.');
    }
}
