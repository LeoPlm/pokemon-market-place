<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Droit d'un membre de l'équipe sur un autre compte (back office)
 */
class UserPolicy
{
    /**
     * Suspendre un compte : un modérateur suspend des utilisateurs.
     * un admin peut suspendre des modérateurs, mais personnes ne peut suspendre un admin
     */
    public function suspend(User $actor, User $target): bool
    {
        return ! $target->isSuspended() && $this->outranks($actor, $target);
    }

    /**
     * Lever une suspension même hiérarchie
     */
    public function unsuspend(User $actor, User $target): bool
    {
        return $target->isSuspended() && $this->outranks($actor, $target);
    }

    /**
     * Changer le role d'un compte: réserver à l'admin, et jamais sur un autre admin
     */
    public function changeRole(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->isSuspended() && ! $target->isAdmin();
    }

    /**
     * L'auteur de l'action est-il au dessus de la cible dans la hiérarchie ?
     */
    private function outranks(User $actor, User $target): bool
    {
        if ($actor->is($target) || ! $actor->canModerate()) {
            return false;
        }

        return match ($actor->role) {
            UserRole::Admin => $target->role !== UserRole::Admin,
            UserRole::Moderator => $target->role === UserRole::User,
            default => false,
        };
    }
}
