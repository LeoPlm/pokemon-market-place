<?php

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email au destinataire d'un message resté non lu (tâche n° 28). Envoyé en différé par la queue :
 * au moment de l'envoi, shouldSend() relit le message, et l'email est annulé s'il a été lu entre-temps.
 */
class NewMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Message $message) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->message->fresh()?->read_at === null;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $conversation = $this->message->conversation;

        return (new MailMessage)
            ->subject('Nouveau message de '.$this->message->sender->username)
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line($this->message->sender->username.' vous a écrit à propos de « '.$conversation->listing->card->title().' ».')
            ->action('Lire le message', route('messages.index', $conversation));
    }
}
