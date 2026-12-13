<?php

namespace App\Actions\Messaging;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * « Contacter le vendeur » : ouvre la conversation de cet acheteur sur cette annonce, ou rouvre celle qui existe
 * déjà (RG-31 : une seule conversation par couple annonce / acheteur, garantie par un index unique en base).
 * Le droit (ConversationPolicy::create) est contrôlé avant l'appel.
 */
class StartConversation
{
    public function handle(User $buyer, Listing $listing): Conversation
    {
        $existing = $this->find($buyer, $listing);

        if ($existing !== null) {
            return $existing;
        }

        try {
            $conversation = new Conversation;
            $conversation->forceFill(['listing_id' => $listing->id, 'buyer_id' => $buyer->id])->save();

            return $conversation;
        } catch (UniqueConstraintViolationException) {
            // Deux clics simultanés : l'index unique a refusé le doublon, on renvoie celle créée par l'autre requête
            return $this->find($buyer, $listing) ?? throw new \LogicException('Conversation introuvable.');
        }
    }

    private function find(User $buyer, Listing $listing): ?Conversation
    {
        return Conversation::query()->where('listing_id', $listing->id)->where('buyer_id', $buyer->id)->first();
    }
}
