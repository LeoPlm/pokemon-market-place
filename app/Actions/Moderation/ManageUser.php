<?php

namespace App\Actions\Moderation;

use App\Enums\ModerationAction;
use App\Enums\UserRole;
use App\Models\ModerationLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Gestion des comptes depuis le back-office : suspendre et réactiver (US-23), changer le rôle (US-24, admin).
 * Les droits (UserPolicy : hiérarchie des rôles) sont contrôlés avant l'appel. Chaque action est journalisée.
 * Un compte suspendu garde l'accès à ses commandes en cours, mais ne peut plus publier, acheter, commenter
 * ni écrire (User::isActive).
 */
class ManageUser
{
    public function suspend(User $moderator, User $target, string $reason): void
    {
        DB::transaction(function () use ($moderator, $target, $reason) {
            $target->suspend();
            ModerationLog::record($moderator, ModerationAction::UserSuspended, $target, $reason);
        });
    }

    public function unsuspend(User $moderator, User $target): void
    {
        DB::transaction(function () use ($moderator, $target) {
            $target->unsuspend();
            ModerationLog::record($moderator, ModerationAction::UserUnsuspended, $target);
        });
    }

    public function changeRole(User $admin, User $target, UserRole $role): void
    {
        DB::transaction(function () use ($admin, $target, $role) {
            $previous = $target->role;
            $target->forceFill(['role' => $role])->save();
            ModerationLog::record($admin, ModerationAction::RoleChanged, $target, $previous->label().' → '.$role->label());
        });
    }
}
