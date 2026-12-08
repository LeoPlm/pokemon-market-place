<?php

namespace App\Policies;

use App\Models\Checkout;
use App\Models\User;

/**
 * Droits sur un paiement : seul l'acheteur qui l'a lancé le voit et peut l'annuler.
 * Les numéros de paiement se suivent : sans ce contrôle, n'importe qui pourrait annuler celui d'un autre.
 */
class CheckoutPolicy
{
    public function view(User $user, Checkout $checkout): bool
    {
        return $checkout->buyer_id === $user->id;
    }

    public function cancel(User $user, Checkout $checkout): bool
    {
        return $this->view($user, $checkout) && $checkout->isPending();
    }
}
