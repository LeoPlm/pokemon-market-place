<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

/**
 * Droits sur les commentaires publics d'une annonce.
 */
class CommentPolicy
{
    /**
     * Commenter (ou répondre) : tout compte actif, équipe comprise (section 4 d'AGENT.md).
     */
    public function create(User $user): bool
    {
        return $user->isActive();
    }

    /**
     * Modifier : son propre commentaire, s'il n'a pas été masqué par la modération.
     */
    public function update(User $user, Comment $comment): bool
    {
        return $comment->user()->is($user)
            && $user->isActive()
            && ! $comment->is_hidden;
    }

    /**
     * Supprimer : son propre commentaire (RG-30), avec ses réponses. Refusé s'il est masqué, ou si lui ou une de ses
     * réponses a été signalé : la modération doit pouvoir le consulter (et les signalements pointent dessus en base).
     */
    public function delete(User $user, Comment $comment): bool
    {
        return $comment->user()->is($user)
            && ! $comment->is_hidden
            && ! $comment->reports()->exists()
            && ! $comment->replies()->whereHas('reports')->exists();
    }

    public function hide(User $user, Comment $comment): bool
    {
        return $user->canModerate() && ! $comment->is_hidden;
    }

    public function unhide(User $user, Comment $comment): bool
    {
        return $user->canModerate() && $comment->is_hidden;
    }
}
