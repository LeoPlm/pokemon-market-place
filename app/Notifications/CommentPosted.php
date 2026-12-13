<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Notifications\Concerns\SentByMailAndSite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Email au vendeur quand on commente son annonce, ou à l'auteur d'une question quand on lui répond (US-11).
 */
class CommentPosted extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Comment $comment) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => $this->comment->parent_id === null ? 'Nouvelle question sur votre annonce' : 'Nouvelle réponse à un commentaire',
            'body' => $this->comment->user->username.' : '.Str::limit($this->comment->content, 100),
            'url' => $this->comment->listing->url().'#commentaires',
        ];
    }

    /**
     * L'email part par la queue : il est annulé si le commentaire a été supprimé ou masqué entre-temps.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->comment->fresh()?->is_hidden === false;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $listing = $this->comment->listing;
        $author = $this->comment->user->username;

        return (new MailMessage)
            ->subject($this->comment->parent_id === null ? 'Nouvelle question sur votre annonce' : 'Nouvelle réponse à un commentaire')
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line($author.($this->comment->parent_id === null ? ' a commenté' : ' a répondu à un commentaire sur').' l\'annonce « '.$listing->card->title().' ».')
            ->action('Lire et répondre', $listing->url().'#commentaires');
    }
}
