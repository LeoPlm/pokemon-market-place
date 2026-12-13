<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;

/**
 * Droits sur les avis (RG-28, RG-29). Permis même suspendu : laisser un avis termine la commande.
 */
class ReviewPolicy
{
    /**
     * Noter le vendeur : l'acheteur, sur une commande terminée, une seule fois, dans les 14 jours (RG-28).
     * Appel : $user->can('create', [Review::class, $order]).
     */
    public function create(User $user, Order $order): bool
    {
        return $order->buyer()->is($user)
            && $order->status === OrderStatus::Completed
            && $order->reviewDeadline()?->isFuture() === true
            && ! $order->review()->exists();
    }

    /**
     * Répondre à un avis : le vendeur noté, une seule fois (RG-29).
     */
    public function reply(User $user, Review $review): bool
    {
        return $review->seller_reply === null && $review->order->isSoldBy($user);
    }
}
