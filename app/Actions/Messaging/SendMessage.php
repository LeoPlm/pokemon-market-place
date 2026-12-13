<?php

namespace App\Actions\Messaging;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\NewMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Envoie un message dans une conversation (RG-31). Le droit (ConversationPolicy::sendMessage) et la validation
 * du contenu (1 à 2 000 caractères) sont faits avant l'appel.
 * - anti-spam : 10 messages par minute et par utilisateur au plus (paramétrable) ;
 * - le destinataire reçoit un email si le message est toujours non lu après quelques minutes.
 * Le contenu est stocké tel quel et affiché échappé ({{ }}) : jamais interprété comme du HTML.
 */
class SendMessage
{
    /**
     * @throws ValidationException si l'utilisateur envoie trop de messages
     */
    public function handle(User $sender, Conversation $conversation, string $content): Message
    {
        $key = 'send-message:'.$sender->id;

        if (RateLimiter::tooManyAttempts($key, (int) config('marketplace.messages.per_minute'))) {
            throw ValidationException::withMessages([
                'content' => 'Vous envoyez trop de messages. Réessayez dans '.RateLimiter::availableIn($key).' secondes.',
            ]);
        }

        RateLimiter::hit($key, 60);

        $message = new Message(['content' => $content]);
        $message->forceFill(['conversation_id' => $conversation->id, 'sender_id' => $sender->id])->save();
        $conversation->touch(); // la conversation remonte en tête de liste

        $recipient = $conversation->otherParticipant($sender);
        $recipient->notify(
            (new NewMessage($message))->delay(now()->addMinutes((int) config('marketplace.messages.notify_after_minutes')))
        );

        return $message;
    }
}
