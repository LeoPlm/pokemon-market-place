<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

/**
 * Droits sur une commande. Un utilisateur suspendu peut terminer ses commandes en cours :
 * ces règles ne demandent donc pas un compte actif.
 */
class OrderPolicy
{
    /**
     * Voir une commande : son acheteur, son vendeur, et l'équipe (pour trancher un litige).
     */
    public function view(User $user, Order $order): bool
    {
        return $order->buyer()->is($user)
            || $order->isSoldBy($user)
            || $user->canModerate();
    }

    /**
     * Saisir le numéro de suivi : le vendeur, sur une commande payée.
     */
    public function ship(User $user, Order $order): bool
    {
        return $order->status === OrderStatus::Paid && $order->isSoldBy($user);
    }

    /**
     * Confirmer la réception : l'acheteur, sur une commande expédiée.
     */
    public function confirmReception(User $user, Order $order): bool
    {
        return $order->buyer()->is($user) && $order->status === OrderStatus::Shipped;
    }

    /**
     * Annuler la vente (RG-22) : le vendeur, avant l'expédition. L'acheteur ne peut pas annuler après paiement.
     */
    public function cancel(User $user, Order $order): bool
    {
        return $order->status === OrderStatus::Paid && $order->isSoldBy($user);
    }
}
