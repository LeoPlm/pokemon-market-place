<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Listing;
use App\Notifications\Concerns\SentByMailAndSite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email à l'auteur d'un contenu masqué par la modération, avec le motif (RG-12).
 */
class ContentHidden extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Listing|Comment $content, public string $reason) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => $this->content instanceof Listing ? 'Annonce masquée par la modération' : 'Commentaire masqué par la modération',
            'body' => 'Motif : '.$this->reason,
            'url' => $this->content instanceof Listing ? $this->content->url() : $this->content->listing->url(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $what = $this->content instanceof Listing
            ? 'Votre annonce « '.$this->content->card->title().' »'
            : 'Votre commentaire sur l\'annonce « '.$this->content->listing->card->title().' »';

        return (new MailMessage)
            ->subject('Contenu masqué par la modération')
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line($what.' a été '.($this->content instanceof Listing ? 'masquée' : 'masqué').' par l\'équipe de modération.')
            ->line('Motif : '.$this->reason)
            ->line('Une question ou un désaccord ? Écrivez-nous.')
            ->action('Contacter le SAV', route('contact'));
    }
}
