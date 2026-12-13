<?php

namespace App\Policies;

use App\Enums\ListingStatus;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;

/**
 * Droits sur la messagerie privée acheteur-vendeur (RG-31).
 */
class ConversationPolicy
{
    /**
     * Lire une conversation : uniquement ses deux participants, l'acheteur et le vendeur de l'annonce.
     */
    public function view(User $user, Conversation $conversation): bool
    {
        return $this->isParticipant($user, $conversation);
    }

    /**
     * Contacter le vendeur d'une annonce : compte actif hors équipe, jamais sur sa propre annonce, et
     * annonce disponible (question avant l'achat) ou achetée par lui (question après l'achat, tâche n° 28).
     * Appel : $user->can('create', [Conversation::class, $listing]).
     */
    public function create(User $user, Listing $listing): bool
    {
        return $user->canTrade()
            && ! $listing->seller()->is($user)
            && ($listing->status === ListingStatus::Available || $listing->order?->buyer_id === $user->id);
    }

    /**
     * Écrire un message : participant, et compte actif (un suspendu ne peut plus écrire).
     */
    public function sendMessage(User $user, Conversation $conversation): bool
    {
        return $this->isParticipant($user, $conversation) && $user->isActive();
    }

    private function isParticipant(User $user, Conversation $conversation): bool
    {
        return $conversation->buyer()->is($user)
            || $conversation->listing->seller()->is($user);
    }
}
