<?php

namespace App\Policies;

use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\User;

/**
 * Droits sur les litiges (RG-26).
 */
class DisputePolicy
{
    /**
     * Ouvrir un litige : l'acheteur, sur une commande expédiée et pas encore confirmée,
     * une seule fois. Permis même suspendu. Appel : $user->can('create', [Dispute::class, $order]).
     */
    public function create(User $user, Order $order): bool
    {
        return $order->buyer()->is($user)
            && $order->status === OrderStatus::Shipped
            && ! $order->dispute()->exists();
    }

    /**
     * Consulter un litige : l'acheteur, le vendeur et l'équipe.
     */
    public function view(User $user, Dispute $dispute): bool
    {
        return $dispute->order->buyer()->is($user)
            || $dispute->order->isSoldBy($user)
            || $user->canModerate();
    }

    /**
     * Trancher : un membre de l'équipe non suspendu, sur un litige encore ouvert.
     */
    public function resolve(User $user, Dispute $dispute): bool
    {
        return $user->canModerate() && $dispute->status === DisputeStatus::Open;
    }

    /**
     * Écrire dans le fil du litige : l'acheteur, le vendeur et l'équipe, tant qu'il est ouvert.
     */
    public function reply(User $user, Dispute $dispute): bool
    {
        return $dispute->status === DisputeStatus::Open && $this->view($user, $dispute);
    }
}
